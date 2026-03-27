<?php

namespace App\Application\Backups\Services;

use App\Application\Audit\AuditLogService;
use App\Application\StorageTargets\Support\ArtifactObjectStorageService;
use App\Domain\Backups\Enums\BackupArtifactPurgeStatus;
use App\Models\BackupArtifact;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class BackupArtifactPurgeService
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly ArtifactObjectStorageService $artifactObjectStorage,
    ) {}

    /**
     * @return array{queued: int, stale_requeued: int}
     */
    public function queueExpiredArtifacts(int $chunk = 100): array
    {
        $chunk = min(max($chunk, 1), 500);
        $queued = 0;
        $staleRequeued = 0;
        $staleBefore = now()->subSeconds(max((int) config('backups.artifact_purge_stale_after_seconds', 1800), 60));

        BackupArtifact::query()
            ->whereNull('deleted_at')
            ->whereNotNull('retention_expires_at')
            ->where('retention_expires_at', '<=', now())
            ->where(function ($query) use ($staleBefore): void {
                $query
                    ->where(function ($readyQuery): void {
                        $readyQuery
                            ->whereIn('purge_status', [
                                BackupArtifactPurgeStatus::Active->value,
                                BackupArtifactPurgeStatus::Failed->value,
                            ])
                            ->where(function ($scheduleQuery): void {
                                $scheduleQuery
                                    ->whereNull('purge_scheduled_at')
                                    ->orWhere('purge_scheduled_at', '<=', now());
                            });
                    })
                    ->orWhere(function ($staleQuery) use ($staleBefore): void {
                        $staleQuery
                            ->where('purge_status', BackupArtifactPurgeStatus::Queued->value)
                            ->whereNotNull('purge_requested_at')
                            ->where('purge_requested_at', '<=', $staleBefore);
                    });
            })
            ->orderBy('id')
            ->chunkById($chunk, function ($artifacts) use (&$queued, &$staleRequeued, $staleBefore): void {
                foreach ($artifacts as $artifact) {
                    $wasStale = $artifact->purge_status === BackupArtifactPurgeStatus::Queued
                        && $artifact->purge_requested_at !== null
                        && $artifact->purge_requested_at->lte($staleBefore);

                    if (! $this->queueArtifactPurge($artifact->getKey(), 'retention_expired', 'automatic', $wasStale)) {
                        continue;
                    }

                    $queued++;
                    $staleRequeued += $wasStale ? 1 : 0;
                }
            });

        return [
            'queued' => $queued,
            'stale_requeued' => $staleRequeued,
        ];
    }

    public function queueArtifactPurge(
        int $artifactId,
        string $reason = 'retention_expired',
        string $trigger = 'automatic',
        bool $staleRequeue = false,
    ): bool {
        return DB::transaction(function () use ($artifactId, $reason, $trigger, $staleRequeue): bool {
            $artifact = BackupArtifact::query()
                ->with(['workspace', 'policy'])
                ->whereKey($artifactId)
                ->lockForUpdate()
                ->first();

            if ($artifact === null || $artifact->trashed() || $artifact->purged_at !== null) {
                return false;
            }

            if ($artifact->retention_expires_at === null || $artifact->retention_expires_at->isFuture()) {
                return false;
            }

            $artifact->forceFill([
                'purge_status' => BackupArtifactPurgeStatus::Queued,
                'purge_requested_at' => now(),
                'purge_last_error' => null,
                'purge_scheduled_at' => now(),
                'deletion_reason' => $artifact->deletion_reason ?: $reason,
            ])->save();

            \App\Jobs\PurgeBackupArtifactJob::dispatch(
                artifactId: $artifact->getKey(),
                reason: $reason,
                trigger: $trigger,
            )->onQueue((string) config('backups.artifact_purge_queue', 'default'))->afterCommit();

            $this->auditLogService->record(
                event: 'backup_artifact.purge_queued',
                workspace: $artifact->workspace,
                auditable: $artifact,
                metadata: [
                    'artifact_public_id' => $artifact->public_id,
                    'storage_path' => $artifact->storage_path,
                    'purge_status' => $artifact->purge_status?->value,
                    'deletion_reason' => $artifact->deletion_reason,
                    'trigger' => $trigger,
                    'stale_requeue' => $staleRequeue,
                ],
            );

            return true;
        });
    }

    public function executePurge(int $artifactId, string $reason = 'retention_expired', string $trigger = 'automatic'): void
    {
        $artifact = DB::transaction(function () use ($artifactId, $reason): ?BackupArtifact {
            $artifact = BackupArtifact::withTrashed()
                ->with(['workspace', 'storageTarget'])
                ->whereKey($artifactId)
                ->lockForUpdate()
                ->first();

            if ($artifact === null || $artifact->purged_at !== null) {
                return null;
            }

            $artifact->forceFill([
                'purge_status' => BackupArtifactPurgeStatus::Queued,
                'purge_requested_at' => $artifact->purge_requested_at ?? now(),
                'purge_last_error' => null,
                'purge_attempts' => (int) $artifact->purge_attempts + 1,
                'deletion_reason' => $artifact->deletion_reason ?: $reason,
            ])->save();

            return $artifact;
        });

        if ($artifact === null) {
            return;
        }

        try {
            $this->artifactObjectStorage->deleteArtifactObject($artifact);

            DB::transaction(function () use ($artifactId, $reason, $trigger): void {
                $lockedArtifact = BackupArtifact::withTrashed()
                    ->with(['workspace', 'storageTarget'])
                    ->whereKey($artifactId)
                    ->lockForUpdate()
                    ->first();

                if ($lockedArtifact === null || $lockedArtifact->purged_at !== null) {
                    return;
                }

                $timestamp = now();

                $lockedArtifact->forceFill([
                    'purge_status' => BackupArtifactPurgeStatus::Purged,
                    'purged_at' => $timestamp,
                    'purge_last_error' => null,
                    'purge_scheduled_at' => $timestamp,
                    'deletion_reason' => $lockedArtifact->deletion_reason ?: $reason,
                ])->save();

                if (! $lockedArtifact->trashed()) {
                    $lockedArtifact->delete();
                }

                $this->auditLogService->record(
                    event: 'backup_artifact.purged',
                    workspace: $lockedArtifact->workspace,
                    auditable: $lockedArtifact,
                    metadata: [
                        'artifact_public_id' => $lockedArtifact->public_id,
                        'storage_path' => $lockedArtifact->storage_path,
                        'purge_status' => $lockedArtifact->purge_status?->value,
                        'purge_attempts' => $lockedArtifact->purge_attempts,
                        'deletion_reason' => $lockedArtifact->deletion_reason,
                        'trigger' => $trigger,
                    ],
                );
            });
        } catch (Throwable $throwable) {
            $this->markPurgeFailure($artifactId, $throwable, $reason, $trigger);
            report($throwable);
        }
    }

    private function markPurgeFailure(int $artifactId, Throwable $throwable, string $reason, string $trigger): void
    {
        DB::transaction(function () use ($artifactId, $throwable, $reason, $trigger): void {
            $artifact = BackupArtifact::withTrashed()
                ->with('workspace')
                ->whereKey($artifactId)
                ->lockForUpdate()
                ->first();

            if ($artifact === null || $artifact->purged_at !== null) {
                return;
            }

            $delayMinutes = $this->retryDelayMinutes((int) $artifact->purge_attempts);

            $artifact->forceFill([
                'purge_status' => BackupArtifactPurgeStatus::Failed,
                'purge_last_error' => str($throwable->getMessage())->limit(500)->toString(),
                'purge_scheduled_at' => now()->addMinutes($delayMinutes),
                'deletion_reason' => $artifact->deletion_reason ?: $reason,
            ])->save();

            Log::warning('Backup artifact purge failed.', [
                'artifact_public_id' => $artifact->public_id,
                'storage_path' => $artifact->storage_path,
                'purge_attempts' => $artifact->purge_attempts,
                'retry_delay_minutes' => $delayMinutes,
                'trigger' => $trigger,
            ]);

            $this->auditLogService->record(
                event: 'backup_artifact.purge_failed',
                workspace: $artifact->workspace,
                auditable: $artifact,
                metadata: [
                    'artifact_public_id' => $artifact->public_id,
                    'storage_path' => $artifact->storage_path,
                    'purge_status' => $artifact->purge_status?->value,
                    'purge_attempts' => $artifact->purge_attempts,
                    'retry_delay_minutes' => $delayMinutes,
                    'deletion_reason' => $artifact->deletion_reason,
                    'trigger' => $trigger,
                    'error' => str($throwable->getMessage())->limit(500)->toString(),
                ],
            );
        });
    }

    private function retryDelayMinutes(int $attempts): int
    {
        $baseMinutes = max((int) config('backups.artifact_purge_retry_base_minutes', 15), 1);

        return min($baseMinutes * max($attempts, 1), 12 * 60);
    }
}
