<?php

namespace App\Application\Backups\Services;

use App\Application\StorageAccounting\Services\StorageAccountingService;
use App\Application\Subscriptions\Services\WorkspaceEntitlementService;
use App\Application\Subscriptions\Services\WorkspaceLimitEnforcer;
use App\Domain\StorageAccounting\Enums\StorageMode;
use App\Models\BackupJob;
use App\Models\BackupPolicy;
use App\Models\Workspace;

class ManagedStorageBackupEligibilityService
{
    public function __construct(
        private readonly WorkspaceEntitlementService $entitlements,
        private readonly WorkspaceLimitEnforcer $workspaceLimitEnforcer,
        private readonly StorageAccountingService $storageAccounting,
    ) {}

    /**
     * @return array{reserved_bytes: int, reservation_source: string}
     */
    public function prepareReservation(BackupPolicy $policy, string $jobPublicId): array
    {
        $workspace = $policy->relationLoaded('workspace') ? $policy->workspace : $policy->workspace()->firstOrFail();
        $workspace = $this->entitlements->lockWorkspace($workspace);

        $this->entitlements->ensureManagedStorageReady($workspace);
        $this->workspaceLimitEnforcer->ensureArtifactRetentionWithinLimit($workspace, (int) $policy->retention_days);

        ['bytes' => $reservationBytes, 'source' => $reservationSource] = $this->estimateReservation($policy, $workspace);
        $usage = $this->storageAccounting->lockUsageRecord($workspace, StorageMode::PlatformManaged);
        $currentConsumedBytes = (int) $usage->used_bytes + (int) $usage->reserved_bytes;

        $this->entitlements->ensureManagedStorageQuotaAvailable(
            workspace: $workspace,
            requestedBytes: $currentConsumedBytes + $reservationBytes,
            currentBytes: $currentConsumedBytes,
            extraMeta: [
                'current_used_bytes' => (int) $usage->used_bytes,
                'current_reserved_bytes' => (int) $usage->reserved_bytes,
                'reservation_bytes' => $reservationBytes,
                'reservation_source' => $reservationSource,
            ],
        );

        $this->storageAccounting->reserveCapacity(
            workspace: $workspace,
            storageMode: StorageMode::PlatformManaged,
            bytes: $reservationBytes,
            artifactCount: 1,
            metadata: [
                'reason' => 'backup_job_queued',
                'backup_policy_id' => $policy->getKey(),
                'job_public_id' => $jobPublicId,
                'reservation_source' => $reservationSource,
            ],
        );

        return [
            'reserved_bytes' => $reservationBytes,
            'reservation_source' => $reservationSource,
        ];
    }

    public function ensureJobDispatchable(BackupJob $job): void
    {
        if (! $this->usesPlatformManagedStorage($job)) {
            return;
        }

        $workspace = $this->workspaceForJob($job);
        $workspace = $this->entitlements->lockWorkspace($workspace);

        $this->entitlements->ensureManagedStorageReady($workspace);
        $this->workspaceLimitEnforcer->ensureArtifactRetentionWithinLimit($workspace, $this->retentionDaysForJob($job));

        $usage = $this->storageAccounting->lockUsageRecord($workspace, StorageMode::PlatformManaged);
        $currentConsumedBytes = (int) $usage->used_bytes + (int) $usage->reserved_bytes;

        $this->entitlements->ensureManagedStorageQuotaAvailable(
            workspace: $workspace,
            requestedBytes: $currentConsumedBytes,
            currentBytes: $currentConsumedBytes,
            extraMeta: [
                'current_used_bytes' => (int) $usage->used_bytes,
                'current_reserved_bytes' => (int) $usage->reserved_bytes,
            ],
        );

        if ($this->reservationIsActive($job)) {
            return;
        }

        $policy = $job->relationLoaded('policy') ? $job->policy : $job->policy()->with('workspace')->first();
        ['reserved_bytes' => $reservedBytes, 'reservation_source' => $reservationSource] = $policy instanceof BackupPolicy
            ? $this->prepareReservation($policy, $job->public_id)
            : $this->reserveFallbackForLegacyJob($job, $workspace);

        $job->forceFill([
            'managed_storage_reserved_bytes' => $reservedBytes,
            'managed_storage_reservation_source' => $reservationSource,
            'managed_storage_reserved_at' => now(),
            'managed_storage_reservation_released_at' => null,
        ])->save();
    }

    public function ensureArtifactCanBeRegistered(BackupJob $job, int $artifactSizeBytes): void
    {
        if (! $this->usesPlatformManagedStorage($job)) {
            return;
        }

        $workspace = $this->workspaceForJob($job);
        $workspace = $this->entitlements->lockWorkspace($workspace);

        $this->entitlements->ensureManagedStorageReady($workspace);
        $this->workspaceLimitEnforcer->ensureArtifactRetentionWithinLimit($workspace, $this->retentionDaysForJob($job));

        $usage = $this->storageAccounting->lockUsageRecord($workspace, StorageMode::PlatformManaged);
        $currentConsumedBytes = (int) $usage->used_bytes + (int) $usage->reserved_bytes;

        $this->entitlements->ensureManagedStorageQuotaAvailable(
            workspace: $workspace,
            requestedBytes: $currentConsumedBytes,
            currentBytes: $currentConsumedBytes,
            extraMeta: [
                'current_used_bytes' => (int) $usage->used_bytes,
                'current_reserved_bytes' => (int) $usage->reserved_bytes,
                'artifact_size_bytes' => $artifactSizeBytes,
            ],
        );

        $reservedBytes = $this->activeReservationBytes($job);
        $additionalBytes = max($artifactSizeBytes - $reservedBytes, 0);

        if ($additionalBytes <= 0) {
            return;
        }

        $this->entitlements->ensureManagedStorageQuotaAvailable(
            workspace: $workspace,
            requestedBytes: $currentConsumedBytes + $additionalBytes,
            currentBytes: $currentConsumedBytes,
            extraMeta: [
                'current_used_bytes' => (int) $usage->used_bytes,
                'current_reserved_bytes' => (int) $usage->reserved_bytes,
                'reserved_bytes' => $reservedBytes,
                'artifact_size_bytes' => $artifactSizeBytes,
                'additional_required_bytes' => $additionalBytes,
                'reservation_source' => $job->managed_storage_reservation_source,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function releaseReservation(BackupJob $job, string $reason, array $metadata = []): BackupJob
    {
        if (! $this->usesPlatformManagedStorage($job) || ! $this->reservationIsActive($job)) {
            return $job;
        }

        $workspace = $this->workspaceForJob($job);

        $this->storageAccounting->releaseReservedCapacity(
            workspace: $workspace,
            storageMode: StorageMode::PlatformManaged,
            bytes: (int) $job->managed_storage_reserved_bytes,
            artifactCount: 1,
            metadata: array_merge($metadata, [
                'reason' => $reason,
                'job_public_id' => $job->public_id,
                'backup_policy_id' => $job->backup_policy_id,
                'reservation_source' => $job->managed_storage_reservation_source,
            ]),
        );

        $job->forceFill([
            'managed_storage_reservation_released_at' => now(),
        ])->save();

        return $job->fresh(['policy', 'workspace']) ?? $job;
    }

    public function usesPlatformManagedStorage(BackupJob $job): bool
    {
        return data_get($job->payload, 'storage_target.source') === 'platform_managed';
    }

    private function activeReservationBytes(BackupJob $job): int
    {
        if (! $this->reservationIsActive($job)) {
            return 0;
        }

        return max((int) $job->managed_storage_reserved_bytes, 0);
    }

    private function reservationIsActive(BackupJob $job): bool
    {
        return (int) $job->managed_storage_reserved_bytes > 0
            && $job->managed_storage_reservation_released_at === null;
    }

    private function workspaceForJob(BackupJob $job): Workspace
    {
        return $job->relationLoaded('workspace')
            ? $job->workspace
            : Workspace::query()->findOrFail($job->workspace_id);
    }

    private function retentionDaysForJob(BackupJob $job): int
    {
        return max((int) data_get($job->payload, 'policy.retention_days', 1), 1);
    }

    /**
     * @return array{bytes: int, source: string}
     */
    private function estimateReservation(BackupPolicy $policy, Workspace $workspace): array
    {
        $quotaBytes = $this->entitlements->managedStorageQuotaBytes($workspace);
        $defaultBytes = max((int) config('backups.managed_storage_reservation_default_bytes', 512 * 1024 * 1024), 1);

        $policyArtifactBytes = (int) ($policy->artifacts()
            ->where('storage_mode', StorageMode::PlatformManaged->value)
            ->latest('uploaded_at')
            ->value('size_bytes') ?? 0);

        if ($policyArtifactBytes > 0) {
            return [
                'bytes' => $this->normalizeReservationBytes($policyArtifactBytes, $quotaBytes),
                'source' => 'policy_history',
            ];
        }

        $workspaceArtifactBytes = (int) ($workspace->backupArtifacts()
            ->where('storage_mode', StorageMode::PlatformManaged->value)
            ->latest('uploaded_at')
            ->value('size_bytes') ?? 0);

        if ($workspaceArtifactBytes > 0) {
            return [
                'bytes' => $this->normalizeReservationBytes($workspaceArtifactBytes, $quotaBytes),
                'source' => 'workspace_history',
            ];
        }

        return [
            'bytes' => $this->normalizeReservationBytes($defaultBytes, $quotaBytes),
            'source' => 'default_estimate',
        ];
    }

    /**
     * @return array{reserved_bytes: int, reservation_source: string}
     */
    private function reserveFallbackForLegacyJob(BackupJob $job, Workspace $workspace): array
    {
        $reservationBytes = $this->normalizeReservationBytes(
            max((int) config('backups.managed_storage_reservation_default_bytes', 512 * 1024 * 1024), 1),
            $this->entitlements->managedStorageQuotaBytes($workspace),
        );
        $usage = $this->storageAccounting->lockUsageRecord($workspace, StorageMode::PlatformManaged);
        $currentConsumedBytes = (int) $usage->used_bytes + (int) $usage->reserved_bytes;

        $this->entitlements->ensureManagedStorageQuotaAvailable(
            workspace: $workspace,
            requestedBytes: $currentConsumedBytes + $reservationBytes,
            currentBytes: $currentConsumedBytes,
            extraMeta: [
                'current_used_bytes' => (int) $usage->used_bytes,
                'current_reserved_bytes' => (int) $usage->reserved_bytes,
                'reservation_bytes' => $reservationBytes,
                'reservation_source' => 'legacy_dispatch_fallback',
            ],
        );

        $this->storageAccounting->reserveCapacity(
            workspace: $workspace,
            storageMode: StorageMode::PlatformManaged,
            bytes: $reservationBytes,
            artifactCount: 1,
            metadata: [
                'reason' => 'backup_job_dispatch_fallback',
                'job_public_id' => $job->public_id,
                'backup_policy_id' => $job->backup_policy_id,
                'reservation_source' => 'legacy_dispatch_fallback',
            ],
        );

        return [
            'reserved_bytes' => $reservationBytes,
            'reservation_source' => 'legacy_dispatch_fallback',
        ];
    }

    private function normalizeReservationBytes(int $bytes, ?int $quotaBytes): int
    {
        $bytes = max($bytes, 1);

        if ($quotaBytes === null) {
            return $bytes;
        }

        return min($bytes, max($quotaBytes, 1));
    }
}
