<?php

namespace App\Application\Restores\Actions;

use App\Application\Audit\AuditLogService;
use App\Application\Secrets\Services\JobSecretReferenceService;
use App\Application\StorageTargets\Support\StorageTargetPayloadFactory;
use App\Domain\Backups\Enums\BackupJobStatus;
use App\Domain\Backups\Enums\BackupJobType;
use App\Domain\Restores\Enums\RestoreJobStatus;
use App\Models\BackupJob;
use App\Models\RestoreJob;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ApproveRestoreJobAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly JobSecretReferenceService $jobSecretReferences,
        private readonly StorageTargetPayloadFactory $storageTargetPayloadFactory,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __invoke(
        RestoreJob $restoreJob,
        User $actor,
        array $attributes,
        Request $request,
    ): RestoreJob {
        return DB::transaction(function () use ($restoreJob, $actor, $attributes, $request): RestoreJob {
            $restoreJob->loadMissing([
                'workspace',
                'artifact.storageTarget',
                'artifact.job',
                'target',
                'agent',
            ]);

            if ($restoreJob->status !== RestoreJobStatus::Requested) {
                throw new ConflictHttpException('Only requested restore jobs can be approved.');
            }

            if ($restoreJob->artifact->storageTarget === null) {
                throw new ConflictHttpException('The restore artifact no longer has a usable storage target.');
            }

            $payload = [
                'artifact' => [
                    'id' => $restoreJob->artifact->public_id,
                    'name' => $restoreJob->artifact->name,
                    'storage_provider' => $restoreJob->artifact->storage_provider,
                    'storage_bucket' => $restoreJob->artifact->storage_bucket,
                    'storage_region' => $restoreJob->artifact->storage_region,
                    'storage_endpoint' => $restoreJob->artifact->storage_endpoint,
                    'storage_path' => $restoreJob->artifact->storage_path,
                    'size_bytes' => $restoreJob->artifact->size_bytes,
                    'checksum_sha256' => $restoreJob->artifact->checksum_sha256,
                    'compression_algorithm' => $restoreJob->artifact->compression_algorithm,
                    'encryption_algorithm' => $restoreJob->artifact->encryption_algorithm,
                    'encryption_version' => $restoreJob->artifact->encryption_version,
                    'metadata' => $restoreJob->artifact->metadata,
                ],
                'storage_target' => $this->storageTargetPayloadFactory->forStorageTarget($restoreJob->artifact->storageTarget),
                'restore_target' => [
                    'id' => $restoreJob->target->public_id,
                    'name' => $restoreJob->target->name,
                    'driver' => $restoreJob->target->driver->value,
                    'host' => $restoreJob->target->host,
                    'port' => $restoreJob->target->port,
                    'maintenance_database' => $restoreJob->target->maintenance_database,
                    'database' => $restoreJob->target->database,
                    'username' => $restoreJob->target->username,
                    'ssl_mode' => $restoreJob->target->ssl_mode,
                    'overwrite_existing' => $restoreJob->target->overwrite_existing,
                ],
                'restore_request' => [
                    'id' => $restoreJob->public_id,
                    'target_mode' => $restoreJob->target_mode,
                    'requested_at' => $restoreJob->requested_at?->toIso8601String(),
                ],
            ];

            $executionJob = BackupJob::query()->create([
                'public_id' => (string) Str::ulid(),
                'workspace_id' => $restoreJob->workspace_id,
                'backup_policy_id' => $restoreJob->artifact->backup_policy_id,
                'agent_id' => $restoreJob->agent_id,
                'job_type' => BackupJobType::RestoreDatabase,
                'status' => BackupJobStatus::Pending,
                'progress_percentage' => 0,
                'payload' => $payload,
                'status_message' => 'Restore approval granted. Waiting for agent pickup.',
                'queued_at' => now(),
            ]);

            $secretReference = $this->jobSecretReferences->createForJob(
                job: $executionJob,
                secretPayload: [
                    'storage_target' => $this->storageTargetPayloadFactory->secretPayloadForStorageTarget($restoreJob->artifact->storageTarget),
                    'restore_target' => [
                        'password' => $restoreJob->target->password,
                    ],
                ],
            );

            $executionJob->forceFill([
                'payload' => array_merge($payload, [
                    'secret_reference' => $this->jobSecretReferences->payloadMetadata($secretReference),
                ]),
            ])->save();

            $restoreJob->forceFill([
                'execution_backup_job_id' => $executionJob->getKey(),
                'status' => RestoreJobStatus::Approved,
                'approved_by_id' => $actor->getKey(),
                'approved_at' => now(),
                'approval_note' => $attributes['approval_note'] ?? null,
                'status_message' => 'Restore approved and queued for agent execution.',
                'log_excerpt' => $this->appendLog($restoreJob->log_excerpt, 'Restore approved and queued for agent execution.'),
            ])->save();

            $this->auditLogService->record(
                event: 'restore_job.approved',
                actor: $actor,
                workspace: $restoreJob->workspace,
                auditable: $restoreJob,
                metadata: [
                    'restore_job_id' => $restoreJob->public_id,
                    'execution_job_id' => $executionJob->public_id,
                    'agent_public_id' => $restoreJob->agent->public_id,
                ],
                request: $request,
            );

            return $restoreJob->fresh()->load($this->relations());
        });
    }

    private function appendLog(?string $current, string $message): string
    {
        $line = now()->toIso8601String().' '.$message;

        return trim($current === null || $current === '' ? $line : $current."\n".$line);
    }

    /**
     * @return array<int, string>
     */
    private function relations(): array
    {
        return [
            'artifact.job',
            'artifact.policy',
            'artifact.agent',
            'target',
            'agent',
            'requestedBy',
            'approvedBy',
            'rejectedBy',
            'executionJob',
        ];
    }
}
