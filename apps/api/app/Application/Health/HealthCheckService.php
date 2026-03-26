<?php

namespace App\Application\Health;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class HealthCheckService
{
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
        ];

        $failed = collect($dependencies)->contains(
            fn (array $dependency): bool => $dependency['status'] !== 'ok'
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
}
