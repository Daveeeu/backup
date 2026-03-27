<?php

namespace App\Application\Backups\Actions;

use App\Application\Audit\AuditLogService;
use App\Application\Backups\Services\ManagedStorageBackupEligibilityService;
use App\Application\Secrets\Services\JobSecretReferenceService;
use App\Application\StorageTargets\Support\StorageTargetPayloadFactory;
use App\Domain\Backups\Enums\BackupJobStatus;
use App\Domain\Backups\Enums\BackupJobType;
use App\Domain\StorageAccounting\Enums\StorageMode;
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
        private readonly ManagedStorageBackupEligibilityService $managedStorageBackups,
        private readonly JobSecretReferenceService $jobSecretReferences,
        private readonly StorageTargetPayloadFactory $storageTargetPayloadFactory,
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
            $jobPublicId = (string) Str::ulid();
            $reservation = $storageTarget->isPlatformManaged()
                ? $this->managedStorageBackups->prepareReservation($policy, $jobPublicId)
                : null;

            $payload = [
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
                    'ssl_mode' => $policy->databaseConnection->ssl_mode,
                ],
                'storage_target' => array_merge(
                    $this->storageTargetPayloadFactory->forStorageTarget($storageTarget),
                    [
                        'storage_mode' => StorageMode::fromStorageTargetSource($storageTarget->source)->value,
                    ],
                ),
                'managed_storage' => $reservation === null ? null : [
                    'reserved_bytes' => (int) $reservation['reserved_bytes'],
                    'reservation_source' => $reservation['reservation_source'],
                ],
            ];

            $job = BackupJob::query()->create([
                'public_id' => $jobPublicId,
                'workspace_id' => $policy->workspace_id,
                'backup_policy_id' => $policy->getKey(),
                'agent_id' => $policy->agent_id,
                'job_type' => $jobType,
                'status' => BackupJobStatus::Pending,
                'progress_percentage' => 0,
                'managed_storage_reserved_bytes' => (int) ($reservation['reserved_bytes'] ?? 0),
                'managed_storage_reservation_source' => $reservation['reservation_source'] ?? null,
                'managed_storage_reserved_at' => $reservation !== null ? now() : null,
                'payload' => $payload,
                'queued_at' => now(),
            ]);

            $secretReference = $this->jobSecretReferences->createForJob(
                job: $job,
                secretPayload: [
                    'database_connection' => [
                        'password' => $policy->databaseConnection->password,
                    ],
                    'storage_target' => $this->storageTargetPayloadFactory->secretPayloadForStorageTarget($storageTarget),
                ],
            );

            $job->forceFill([
                'payload' => array_merge($payload, [
                    'secret_reference' => $this->jobSecretReferences->payloadMetadata($secretReference),
                ]),
            ])->save();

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
                    'storage_mode' => StorageMode::fromStorageTargetSource($storageTarget->source)->value,
                    'managed_storage_reserved_bytes' => (int) ($reservation['reserved_bytes'] ?? 0),
                ],
                request: $request,
            );

            return $job->fresh()->load(['policy', 'agent', 'attempts', 'artifacts']);
        });
    }
}
