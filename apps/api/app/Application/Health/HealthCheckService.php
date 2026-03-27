<?php

namespace App\Application\Health;

use App\Application\StorageTargets\Support\PlatformManagedStorageService;
use App\Domain\Backups\Enums\BackupArtifactPurgeStatus;
use App\Domain\StorageAccounting\Enums\StorageMode;
use App\Domain\StorageTargets\Enums\StorageTargetSource;
use App\Models\BackupArtifact;
use App\Models\StorageTarget;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class HealthCheckService
{
    public function __construct(
        private readonly PlatformManagedStorageService $platformManagedStorage,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $ready = $this->readiness();

        return [
            'status' => $ready['status'],
            'service' => 'api',
            'environment' => app()->environment(),
            'timestamp' => now()->toIso8601String(),
            'dependencies' => $ready['dependencies'],
            'checks' => [
                'live' => url('/api/v1/health/live'),
                'ready' => url('/api/v1/health/ready'),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function liveness(): array
    {
        return [
            'status' => 'ok',
            'service' => 'api',
            'timestamp' => now()->toIso8601String(),
        ];
    }

    /**
     * @return array{status: string, dependencies: array<string, array<string, mixed>>}
     */
    public function readiness(): array
    {
        $dependencies = [
            'database' => $this->checkDatabase(),
            'cache' => $this->checkCache(),
            'queue' => $this->checkQueue(),
            'storage' => $this->checkStorage(),
            'managed_storage' => $this->checkManagedStorage(),
        ];

        $failed = collect($dependencies)->contains(
            fn (array $dependency): bool => $dependency['status'] === 'error'
        );

        return [
            'status' => $failed ? 'degraded' : 'ok',
            'dependencies' => $dependencies,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function checkDatabase(): array
    {
        try {
            DB::connection()->select('select 1');

            return [
                'status' => 'ok',
                'driver' => config('database.default'),
            ];
        } catch (Throwable $exception) {
            return [
                'status' => 'error',
                'driver' => config('database.default'),
                'message' => $exception->getMessage(),
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function checkCache(): array
    {
        $key = 'health:'.bin2hex(random_bytes(6));

        try {
            Cache::put($key, 'ok', now()->addSeconds(10));
            $stored = Cache::get($key);
            Cache::forget($key);

            if ($stored !== 'ok') {
                throw new \RuntimeException('Cache round-trip failed.');
            }

            return [
                'status' => 'ok',
                'store' => config('cache.default'),
            ];
        } catch (Throwable $exception) {
            return [
                'status' => 'error',
                'store' => config('cache.default'),
                'message' => $exception->getMessage(),
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function checkQueue(): array
    {
        $connection = (string) config('queue.default');
        $configured = config("queue.connections.{$connection}") !== null;

        return [
            'status' => $configured ? 'ok' : 'error',
            'connection' => $connection,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function checkStorage(): array
    {
        $disk = (string) config('filesystems.default');
        $configuration = config("filesystems.disks.{$disk}", []);
        $driver = (string) ($configuration['driver'] ?? 'unknown');

        try {
            if ($driver === 's3') {
                $configured = filled($configuration['bucket'] ?? null)
                    && filled($configuration['region'] ?? null)
                    && filled($configuration['key'] ?? null)
                    && filled($configuration['secret'] ?? null);

                return [
                    'status' => $configured ? 'ok' : 'error',
                    'disk' => $disk,
                    'driver' => $driver,
                    'configured' => $configured,
                ];
            }

            Storage::disk($disk);

            return [
                'status' => 'ok',
                'disk' => $disk,
                'driver' => $driver,
            ];
        } catch (Throwable $exception) {
            return [
                'status' => 'error',
                'disk' => $disk,
                'driver' => $driver,
                'message' => $exception->getMessage(),
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function checkManagedStorage(): array
    {
        $configured = $this->platformManagedStorage->isConfigured();
        $staleBefore = now()->subSeconds(max((int) config('backups.artifact_purge_stale_after_seconds', 1800), 60));

        try {
            $workspaceTargetCount = StorageTarget::query()
                ->where('source', StorageTargetSource::PlatformManaged->value)
                ->distinct()
                ->count('workspace_id');

            $purgeQueueQuery = BackupArtifact::withTrashed()
                ->where('storage_mode', StorageMode::PlatformManaged->value);

            $queuedArtifactCount = (clone $purgeQueueQuery)
                ->where('purge_status', BackupArtifactPurgeStatus::Queued->value)
                ->count();
            $failedArtifactCount = (clone $purgeQueueQuery)
                ->where('purge_status', BackupArtifactPurgeStatus::Failed->value)
                ->count();
            $staleQueuedArtifactCount = (clone $purgeQueueQuery)
                ->where('purge_status', BackupArtifactPurgeStatus::Queued->value)
                ->whereNotNull('purge_requested_at')
                ->where('purge_requested_at', '<=', $staleBefore)
                ->count();

            $status = (! $configured || $failedArtifactCount > 0 || $staleQueuedArtifactCount > 0)
                ? 'warning'
                : 'ok';

            return [
                'status' => $status,
                'configured' => $configured,
                'provider' => $this->platformManagedStorage->provider()->value,
                'workspace_target_count' => $workspaceTargetCount,
                'queued_purge_artifact_count' => $queuedArtifactCount,
                'failed_purge_artifact_count' => $failedArtifactCount,
                'stale_queued_artifact_count' => $staleQueuedArtifactCount,
                'stale_threshold_seconds' => max((int) config('backups.artifact_purge_stale_after_seconds', 1800), 60),
            ];
        } catch (Throwable $exception) {
            return [
                'status' => 'error',
                'configured' => $configured,
                'provider' => $this->platformManagedStorage->provider()->value,
                'message' => $exception->getMessage(),
            ];
        }
    }
}
