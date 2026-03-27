<?php

namespace App\Application\Subscriptions\Services;

use App\Application\StorageAccounting\Services\StorageAccountingService;
use App\Application\Workspaces\Support\WorkspaceQueryGuard;
use App\Domain\StorageAccounting\Enums\StorageMode;
use App\Domain\StorageTargets\Enums\StorageTargetSource;
use App\Domain\Subscriptions\Enums\PlanLimitKey;
use App\Models\BackupArtifact;
use App\Models\Workspace;

class WorkspaceUsageService
{
    public function __construct(
        private readonly StorageAccountingService $storageAccounting,
        private readonly WorkspaceQueryGuard $workspaceQueryGuard,
    ) {}

    /**
     * @return array<string, int>
     */
    public function snapshot(Workspace $workspace): array
    {
        $this->workspaceQueryGuard->ensureWorkspace($workspace, 'workspace usage snapshot');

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
        $this->workspaceQueryGuard->ensureWorkspace($workspace, 'workspace usage metric query');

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
        $this->workspaceQueryGuard->ensureWorkspace($workspace, 'managed storage usage lookup');

        $exceptBackupArtifactId = (int) ($options['except_backup_artifact_id'] ?? 0);

        if ($exceptBackupArtifactId <= 0) {
            return (int) $this->storageAccounting->usageSummary($workspace, StorageMode::PlatformManaged)['used_bytes'];
        }

        return (int) BackupArtifact::query()
            ->forWorkspace($workspace->getKey())
            ->where('storage_mode', StorageMode::PlatformManaged->value)
            ->whereNull('deleted_at')
            ->when(
                $exceptBackupArtifactId > 0,
                fn ($query) => $query->whereKeyNot($exceptBackupArtifactId)
            )
            ->sum('size_bytes');
    }
}
