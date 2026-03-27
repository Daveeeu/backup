<?php

namespace App\Application\Backups\Actions;

use App\Application\Audit\AuditLogService;
use App\Application\StorageTargets\Services\WorkspaceStorageModeService;
use App\Application\Subscriptions\Services\WorkspaceLimitEnforcer;
use App\Domain\StorageAccounting\Enums\StorageMode;
use App\Models\BackupPolicy;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UpsertBackupPolicyAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly WorkspaceLimitEnforcer $workspaceLimitEnforcer,
        private readonly WorkspaceStorageModeService $workspaceStorageModes,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __invoke(
        User $actor,
        Workspace $workspace,
        array $attributes,
        Request $request,
        ?BackupPolicy $backupPolicy = null,
    ): BackupPolicy {
        $backupPolicy ??= new BackupPolicy([
            'workspace_id' => $workspace->getKey(),
        ]);

        return DB::transaction(function () use ($actor, $workspace, $attributes, $request, $backupPolicy): BackupPolicy {
            $isCreating = ! $backupPolicy->exists;
            $willBeActive = (bool) ($attributes['is_active'] ?? true);
            $storageTarget = $workspace->storageTargets()->findOrFail((int) $attributes['storage_target_id']);
            $storageMode = $this->workspaceStorageModes->validatePolicyStorageMode(
                workspace: $workspace,
                storageTarget: $storageTarget,
                requestedMode: isset($attributes['storage_mode'])
                    ? StorageMode::from((string) $attributes['storage_mode'])
                    : null,
            );

            $this->workspaceLimitEnforcer->ensureActiveBackupPolicySlotAvailable(
                workspace: $workspace,
                willBeActive: $willBeActive,
                backupPolicy: $backupPolicy->exists ? $backupPolicy : null,
            );
            $this->workspaceLimitEnforcer->ensureArtifactRetentionWithinLimit(
                workspace: $workspace,
                retentionDays: (int) $attributes['retention_days'],
            );

            $backupPolicy->fill([
                'workspace_id' => $workspace->getKey(),
                'agent_id' => (int) $attributes['agent_id'],
                'database_connection_id' => (int) $attributes['database_connection_id'],
                'storage_target_id' => $storageTarget->getKey(),
                'name' => trim((string) $attributes['name']),
                'backup_type' => $attributes['backup_type'],
                'schedule_type' => $attributes['schedule_type'],
                'cron_expression' => $this->nullableTrim($attributes['cron_expression'] ?? null),
                'retention_days' => (int) $attributes['retention_days'],
                'compression_enabled' => (bool) ($attributes['compression_enabled'] ?? false),
                'encryption_enabled' => (bool) ($attributes['encryption_enabled'] ?? false),
                'is_active' => $willBeActive,
            ]);

            if ($backupPolicy->schedule_type->value === 'manual') {
                $backupPolicy->cron_expression = null;
            }

            $backupPolicy->save();

            $backupPolicy = $backupPolicy->fresh()->load(['agent', 'databaseConnection', 'storageTarget']);

            $this->auditLogService->record(
                event: $isCreating ? 'backup_policy.created' : 'backup_policy.updated',
                actor: $actor,
                workspace: $workspace,
                auditable: $backupPolicy,
                metadata: [
                    'backup_policy_id' => $backupPolicy->getKey(),
                    'agent_public_id' => $backupPolicy->agent->public_id,
                    'schedule_type' => $backupPolicy->schedule_type->value,
                    'is_active' => $backupPolicy->is_active,
                    'storage_source' => $storageTarget->source->value,
                    'storage_mode' => $storageMode->value,
                ],
                request: $request,
            );

            return $backupPolicy;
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
}
