<?php

namespace App\Application\Backups\Actions;

use App\Application\Audit\AuditLogService;
use App\Application\Backups\Services\BackupArtifactRetentionService;
use App\Application\Backups\Services\ManagedStorageBackupEligibilityService;
use App\Application\StorageTargets\Support\PlatformManagedStorageService;
use App\Application\Subscriptions\Exceptions\WorkspaceFeatureConsentRequiredException;
use App\Application\Subscriptions\Exceptions\WorkspaceFeatureUnavailableException;
use App\Application\Subscriptions\Exceptions\WorkspaceLimitExceededException;
use App\Domain\Backups\Enums\BackupJobStatus;
use App\Domain\StorageAccounting\Enums\StorageMode;
use App\Domain\StorageTargets\Enums\StorageTargetSource;
use App\Models\Agent;
use App\Models\BackupArtifact;
use App\Models\BackupJob;
use App\Models\StorageTarget;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class RegisterBackupArtifactAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly ManagedStorageBackupEligibilityService $managedStorageBackups,
        private readonly PlatformManagedStorageService $platformManagedStorage,
        private readonly BackupArtifactRetentionService $artifactRetention,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __invoke(Agent $agent, BackupJob $job, array $attributes): BackupArtifact
    {
        if (in_array($job->status, [BackupJobStatus::Succeeded, BackupJobStatus::Failed, BackupJobStatus::Cancelled], true)) {
            throw new ConflictHttpException('Backup artifacts can only be registered for in-flight jobs.');
        }

        try {
            return DB::transaction(function () use ($agent, $job, $attributes): BackupArtifact {
                $storageTarget = $this->resolveStorageTarget($job);
                $storageSource = $storageTarget?->source
                    ?? StorageTargetSource::tryFrom((string) data_get($job->payload, 'storage_target.source'))
                    ?? StorageTargetSource::UserProvided;
                $storageMode = StorageMode::fromStorageTargetSource($storageSource);
                $artifact = BackupArtifact::query()->firstOrNew([
                    'backup_job_id' => $job->getKey(),
                    'storage_path' => trim((string) $attributes['storage_path']),
                ]);

                $isCreating = ! $artifact->exists;
                $uploadedAt = $this->normalizeUploadedAt($attributes['uploaded_at'] ?? null);
                $lifecycle = $artifact->exists
                    ? [
                        'retention_days' => $artifact->retention_days,
                        'retention_expires_at' => $artifact->retention_expires_at,
                        'purge_scheduled_at' => $artifact->purge_scheduled_at,
                        'purge_status' => $artifact->purge_status,
                    ]
                    : $this->artifactRetention->lifecycleForJob($job, $uploadedAt);

                if ($storageSource === StorageTargetSource::PlatformManaged) {
                    $this->managedStorageBackups->ensureArtifactCanBeRegistered(
                        job: $job,
                        artifactSizeBytes: (int) $attributes['size_bytes'],
                    );
                }

                $artifact->fill([
                    'public_id' => $artifact->public_id ?: (string) Str::ulid(),
                    'workspace_id' => $job->workspace_id,
                    'backup_job_id' => $job->getKey(),
                    'backup_policy_id' => $job->backup_policy_id,
                    'agent_id' => $agent->getKey(),
                    'storage_target_id' => $storageTarget?->getKey(),
                    'name' => trim((string) $attributes['name']),
                    'storage_source' => $storageSource->value,
                    'storage_mode' => $storageMode->value,
                    'storage_provider' => trim((string) $attributes['storage_provider']),
                    'storage_bucket' => trim((string) $attributes['storage_bucket']),
                    'storage_region' => $this->nullableTrim($attributes['storage_region'] ?? null),
                    'storage_endpoint' => $this->nullableTrim($attributes['storage_endpoint'] ?? null),
                    'storage_path' => trim((string) $attributes['storage_path']),
                    'size_bytes' => (int) $attributes['size_bytes'],
                    'checksum_sha256' => Str::lower(trim((string) $attributes['checksum_sha256'])),
                    'compression_algorithm' => $this->nullableTrim($attributes['compression_algorithm'] ?? null),
                    'encryption_algorithm' => $this->nullableTrim($attributes['encryption_algorithm'] ?? null),
                    'encryption_version' => $this->nullableTrim($attributes['encryption_version'] ?? null),
                    'metadata' => $attributes['metadata'] ?? $artifact->metadata,
                    'uploaded_at' => $uploadedAt,
                    'retention_days' => $lifecycle['retention_days'],
                    'retention_expires_at' => $lifecycle['retention_expires_at'],
                    'purge_scheduled_at' => $lifecycle['purge_scheduled_at'],
                    'purge_status' => $artifact->purged_at === null
                        ? $lifecycle['purge_status']
                        : $artifact->purge_status,
                    'deletion_reason' => null,
                    'purged_at' => null,
                    'purge_requested_at' => null,
                    'purge_last_error' => null,
                ]);

                $artifact->save();

                if ($isCreating) {
                    $job = $this->managedStorageBackups->releaseReservation(
                        job: $job,
                        reason: 'artifact_registered',
                        metadata: [
                            'artifact_public_id' => $artifact->public_id,
                            'storage_path' => $artifact->storage_path,
                        ],
                    );
                }

                $artifact = $artifact->fresh()->load(['job', 'policy', 'agent']);

                $this->auditLogService->record(
                    event: $isCreating ? 'backup_artifact.registered' : 'backup_artifact.updated',
                    actor: null,
                    workspace: $job->workspace,
                    auditable: $artifact,
                    metadata: [
                        'job_public_id' => $job->public_id,
                        'artifact_public_id' => $artifact->public_id,
                        'storage_source' => $artifact->storage_source,
                        'storage_mode' => $artifact->storage_mode?->value,
                        'storage_path' => $artifact->storage_path,
                        'size_bytes' => $artifact->size_bytes,
                        'agent_public_id' => $agent->public_id,
                    ],
                );

                return $artifact;
            });
        } catch (
            WorkspaceFeatureConsentRequiredException|
            WorkspaceFeatureUnavailableException|
            WorkspaceLimitExceededException $exception
        ) {
            if (data_get($job->payload, 'storage_target.source') === StorageTargetSource::PlatformManaged->value) {
                $this->cleanupManagedUpload((string) $attributes['storage_path']);
                $this->managedStorageBackups->releaseReservation(
                    job: $job->fresh() ?? $job,
                    reason: 'artifact_registration_quota_rejected',
                    metadata: [
                        'storage_path' => (string) $attributes['storage_path'],
                    ],
                );
            }

            throw $exception;
        }
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value !== '' ? $value : null;
    }

    private function normalizeUploadedAt(mixed $value): CarbonInterface
    {
        if ($value instanceof CarbonInterface) {
            return $value;
        }

        if (is_string($value) && trim($value) !== '') {
            return CarbonImmutable::parse($value);
        }

        return now();
    }

    private function resolveStorageTarget(BackupJob $job): ?StorageTarget
    {
        $storageTargetId = (int) data_get($job->payload, 'storage_target.id', 0);

        if ($storageTargetId <= 0) {
            return null;
        }

        return StorageTarget::query()->find($storageTargetId);
    }

    private function cleanupManagedUpload(string $storagePath): void
    {
        try {
            $this->platformManagedStorage->deleteObject($storagePath);
        } catch (Throwable $throwable) {
            report($throwable);
        }
    }
}
