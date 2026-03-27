<?php

namespace App\Domain\Subscriptions\Enums;

enum PlanLimitKey: string
{
    case Agents = 'agents';
    case DatabaseConnections = 'database_connections';
    case StorageTargets = 'storage_targets';
    case ActiveBackupPolicies = 'active_backup_policies';
    case ArtifactRetentionDays = 'artifact_retention_days';
    case ManagedStorageQuotaGb = 'managed_storage_quota_gb';

    public function label(): string
    {
        return match ($this) {
            self::Agents => 'Agents',
            self::DatabaseConnections => 'Database connections',
            self::StorageTargets => 'Storage targets',
            self::ActiveBackupPolicies => 'Active backup policies',
            self::ArtifactRetentionDays => 'Artifact retention days',
            self::ManagedStorageQuotaGb => 'Managed storage quota',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Agents => 'Connected agents that can execute backup and restore jobs.',
            self::DatabaseConnections => 'Saved source database definitions inside this workspace.',
            self::StorageTargets => 'User-managed S3 or MinIO compatible destinations.',
            self::ActiveBackupPolicies => 'Enabled backup policies that can actively dispatch new jobs.',
            self::ArtifactRetentionDays => 'Maximum retention period allowed for backup artifact policies.',
            self::ManagedStorageQuotaGb => 'Capacity reserved for platform-managed backup storage.',
        };
    }

    public function unit(): string
    {
        return match ($this) {
            self::ArtifactRetentionDays => 'days',
            self::ManagedStorageQuotaGb => 'gb',
            default => 'count',
        };
    }

    public function includeInUsageSummary(): bool
    {
        return $this !== self::ManagedStorageQuotaGb;
    }

    /**
     * @return list<string>
     */
    public function legacyKeys(): array
    {
        return match ($this) {
            self::Agents => ['max_agents'],
            self::DatabaseConnections => ['max_db_connections', 'max_database_connections', 'backup_sources'],
            self::StorageTargets => ['max_storage_targets', 'backup_sources'],
            self::ActiveBackupPolicies => ['max_active_backup_policies', 'backup_sources'],
            self::ArtifactRetentionDays => ['max_retention_days', 'retention_days'],
            self::ManagedStorageQuotaGb => ['managed_storage_quota'],
        };
    }
}
