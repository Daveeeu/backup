<?php

namespace App\Domain\Subscriptions\Enums;

enum PlanLimitKey: string
{
    case Agents = 'agents';
    case DatabaseConnections = 'database_connections';
    case StorageTargets = 'storage_targets';
    case ActiveBackupPolicies = 'active_backup_policies';
    case ArtifactRetentionDays = 'artifact_retention_days';

    public function label(): string
    {
        return match ($this) {
            self::Agents => 'Agents',
            self::DatabaseConnections => 'Database connections',
            self::StorageTargets => 'Storage targets',
            self::ActiveBackupPolicies => 'Active backup policies',
            self::ArtifactRetentionDays => 'Artifact retention days',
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
        };
    }

    public function unit(): string
    {
        return match ($this) {
            self::ArtifactRetentionDays => 'days',
            default => 'count',
        };
    }

    /**
     * @return list<string>
     */
    public function legacyKeys(): array
    {
        return match ($this) {
            self::DatabaseConnections,
            self::StorageTargets,
            self::ActiveBackupPolicies => ['backup_sources'],
            self::ArtifactRetentionDays => ['retention_days'],
            default => [],
        };
    }
}
