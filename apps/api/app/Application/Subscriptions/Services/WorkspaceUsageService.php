<?php

namespace App\Application\Subscriptions\Services;

use App\Domain\StorageTargets\Enums\StorageTargetSource;
use App\Domain\Subscriptions\Enums\PlanLimitKey;
use App\Models\Workspace;

class WorkspaceUsageService
{
    /**
     * @return array<string, int>
     */
    public function snapshot(Workspace $workspace): array
    {
        return [
            PlanLimitKey::Agents->value => $this->usageForMetric($workspace, PlanLimitKey::Agents),
            PlanLimitKey::DatabaseConnections->value => $this->usageForMetric($workspace, PlanLimitKey::DatabaseConnections),
            PlanLimitKey::StorageTargets->value => $this->usageForMetric($workspace, PlanLimitKey::StorageTargets),
            PlanLimitKey::ActiveBackupPolicies->value => $this->usageForMetric($workspace, PlanLimitKey::ActiveBackupPolicies),
            PlanLimitKey::ArtifactRetentionDays->value => $this->usageForMetric($workspace, PlanLimitKey::ArtifactRetentionDays),
        ];
    }

    /**
     * @param  array<string, int|string|null>  $options
     */
    public function usageForMetric(Workspace $workspace, PlanLimitKey $metric, array $options = []): int
    {
        return match ($metric) {
            PlanLimitKey::Agents => $workspace->agents()->count(),
            PlanLimitKey::DatabaseConnections => $workspace->databaseConnections()->count(),
            PlanLimitKey::StorageTargets => $workspace->storageTargets()
                ->where('source', StorageTargetSource::UserProvided->value)
                ->count(),
            PlanLimitKey::ActiveBackupPolicies => $workspace->backupPolicies()
                ->when(
                    isset($options['except_backup_policy_id']),
                    fn ($query) => $query->whereKeyNot((int) $options['except_backup_policy_id'])
                )
                ->where('is_active', true)
                ->count(),
            PlanLimitKey::ArtifactRetentionDays => (int) ($workspace->backupPolicies()
                ->when(
                    isset($options['except_backup_policy_id']),
                    fn ($query) => $query->whereKeyNot((int) $options['except_backup_policy_id'])
                )
                ->max('retention_days') ?? 0),
            PlanLimitKey::ManagedStorageQuotaGb => (int) ceil(
                $this->managedStorageUsageBytes($workspace, $options) / (1024 * 1024 * 1024)
            ),
        };
    }

    /**
     * @param  array<string, int|string|null>  $options
     */
    public function managedStorageUsageBytes(Workspace $workspace, array $options = []): int
    {
        return (int) $workspace->backupArtifacts()
            ->where('storage_source', StorageTargetSource::PlatformManaged->value)
            ->when(
                isset($options['except_backup_artifact_id']) && (int) $options['except_backup_artifact_id'] > 0,
                fn ($query) => $query->whereKeyNot((int) $options['except_backup_artifact_id'])
            )
            ->sum('size_bytes');
    }
}
