<?php

namespace App\Application\Backups\Actions;

use App\Application\Audit\AuditLogService;
use App\Application\StorageTargets\Support\StorageTargetPayloadFactory;
use App\Application\Subscriptions\Services\WorkspaceEntitlementService;
use App\Domain\Backups\Enums\BackupJobStatus;
use App\Domain\Backups\Enums\BackupJobType;
use App\Models\BackupJob;
use App\Models\BackupPolicy;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateBackupJobAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly StorageTargetPayloadFactory $storageTargetPayloadFactory,
        private readonly WorkspaceEntitlementService $entitlements,
    ) {}

    public function manual(BackupPolicy $policy, User $actor, Request $request): BackupJob
    {
        return $this->create(
            policy: $policy,
            jobType: BackupJobType::BackupDatabase,
            actor: $actor,
            request: $request,
            event: 'backup_job.manually_queued',
        );
    }

    public function scheduled(BackupPolicy $policy): BackupJob
    {
        return $this->create(
            policy: $policy,
            jobType: BackupJobType::BackupDatabase,
            actor: null,
            request: null,
            event: 'backup_job.scheduled',
        );
    }

    private function create(
        BackupPolicy $policy,
        BackupJobType $jobType,
        ?User $actor,
        ?Request $request,
        string $event,
    ): BackupJob {
        return DB::transaction(function () use ($policy, $jobType, $actor, $request, $event): BackupJob {
            $policy->loadMissing(['agent', 'databaseConnection', 'storageTarget', 'workspace']);
            $storageTarget = $policy->storageTarget;
            $workspace = $policy->workspace;

            if ($storageTarget->isPlatformManaged()) {
                $workspace = $this->entitlements->lockWorkspace($workspace);
                $this->entitlements->ensureManagedStorageReady($workspace);

                $currentBytes = $this->entitlements->managedStorageSummary($workspace)['usage_bytes'];
                $this->entitlements->ensureManagedStorageQuotaAvailable($workspace, $currentBytes + 1, $currentBytes);
            }

            $job = BackupJob::query()->create([
                'public_id' => (string) Str::ulid(),
                'workspace_id' => $policy->workspace_id,
                'backup_policy_id' => $policy->getKey(),
                'agent_id' => $policy->agent_id,
                'job_type' => $jobType,
                'status' => BackupJobStatus::Pending,
                'progress_percentage' => 0,
                'payload' => [
                    'policy' => [
                        'id' => $policy->getKey(),
                        'name' => $policy->name,
                        'backup_type' => $policy->backup_type->value,
                        'retention_days' => $policy->retention_days,
                        'compression_enabled' => $policy->compression_enabled,
                        'encryption_enabled' => $policy->encryption_enabled,
                    ],
                    'database_connection' => [
                        'id' => $policy->databaseConnection->getKey(),
                        'name' => $policy->databaseConnection->name,
                        'driver' => $policy->databaseConnection->driver->value,
                        'host' => $policy->databaseConnection->host,
                        'port' => $policy->databaseConnection->port,
                        'database' => $policy->databaseConnection->database,
                        'username' => $policy->databaseConnection->username,
                        'password' => $policy->databaseConnection->password,
                        'ssl_mode' => $policy->databaseConnection->ssl_mode,
                    ],
                    'storage_target' => $this->storageTargetPayloadFactory->forStorageTarget($storageTarget),
                ],
                'queued_at' => now(),
            ]);

            $policy->forceFill([
                'last_dispatched_at' => now(),
            ])->save();

            $this->auditLogService->record(
                event: $event,
                actor: $actor,
                workspace: $workspace,
                auditable: $job,
                metadata: [
                    'backup_policy_id' => $policy->getKey(),
                    'job_public_id' => $job->public_id,
                    'job_type' => $jobType->value,
                    'agent_public_id' => $policy->agent->public_id,
                ],
                request: $request,
            );

            return $job->fresh()->load(['policy', 'agent', 'attempts', 'artifacts']);
        });
    }
}
