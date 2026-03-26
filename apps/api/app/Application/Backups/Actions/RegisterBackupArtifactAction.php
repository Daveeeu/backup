<?php

namespace App\Application\Backups\Actions;

use App\Application\Audit\AuditLogService;
use App\Application\StorageTargets\Support\PlatformManagedStorageService;
use App\Application\Subscriptions\Exceptions\WorkspaceLimitExceededException;
use App\Application\Subscriptions\Services\WorkspaceEntitlementService;
use App\Application\Subscriptions\Services\WorkspaceUsageService;
use App\Domain\Backups\Enums\BackupJobStatus;
use App\Domain\StorageAccounting\Enums\StorageMode;
use App\Domain\StorageTargets\Enums\StorageTargetSource;
use App\Models\Agent;
use App\Models\BackupArtifact;
use App\Models\BackupJob;
use App\Models\StorageTarget;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class RegisterBackupArtifactAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly WorkspaceEntitlementService $entitlements,
        private readonly WorkspaceUsageService $usageService,
        private readonly PlatformManagedStorageService $platformManagedStorage,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __invoke(Agent $agent, BackupJob $job, array $attributes): BackupArtifact
    {
        if (in_array($job->status, [BackupJobStatus::Succeeded, BackupJobStatus::Failed, BackupJobStatus::Cancelled], true)) {
            throw new ConflictHttpException('Backup artifacts can only be registered for in-flight jobs.');
        }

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
            $retentionExpiresAt = $artifact->retention_expires_at;
            $purgeScheduledAt = $artifact->purge_scheduled_at;

            if ($storageSource === StorageTargetSource::PlatformManaged) {
                $workspace = Workspace::query()->findOrFail($job->workspace_id);
                $workspace = $this->entitlements->lockWorkspace($workspace);
                $this->entitlements->ensureManagedStorageReady($workspace);

                $currentBytes = $this->usageService->managedStorageUsageBytes($workspace, [
                    'except_backup_artifact_id' => $artifact->exists ? $artifact->getKey() : null,
                ]);
                $requestedBytes = $currentBytes + (int) $attributes['size_bytes'];

                try {
                    $this->entitlements->ensureManagedStorageQuotaAvailable($workspace, $requestedBytes, $currentBytes);
                } catch (WorkspaceLimitExceededException $exception) {
                    $this->cleanupManagedUpload((string) $attributes['storage_path']);

                    throw $exception;
                }

                $retentionDays = max((int) data_get($job->payload, 'policy.retention_days', 0), 1);
                $retentionExpiresAt = now()->addDays($retentionDays);
                $purgeScheduledAt = $retentionExpiresAt;
            } else {
                $purgeScheduledAt = null;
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
                'uploaded_at' => $attributes['uploaded_at'] ?? now(),
                'retention_expires_at' => $retentionExpiresAt,
                'purge_scheduled_at' => $purgeScheduledAt,
                'deletion_reason' => null,
            ]);

            $artifact->save();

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
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value !== '' ? $value : null;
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
