<?php

namespace App\Application\Backups\Actions;

use App\Application\Audit\AuditLogService;
use App\Application\Backups\Services\ManagedStorageBackupEligibilityService;
use App\Application\Secrets\Services\JobSecretReferenceService;
use App\Domain\Backups\Enums\BackupJobStatus;
use App\Models\BackupJob;
use Illuminate\Support\Facades\DB;
use Throwable;

class RejectBackupJobDispatchAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly ManagedStorageBackupEligibilityService $managedStorageBackups,
        private readonly JobSecretReferenceService $jobSecretReferences,
    ) {}

    /**
     * @param  array<string, mixed>  $result
     */
    public function __invoke(
        BackupJob $job,
        Throwable $throwable,
        string $reason = 'dispatch_validation_failed',
        array $result = [],
    ): BackupJob {
        return DB::transaction(function () use ($job, $throwable, $reason, $result): BackupJob {
            $job = BackupJob::query()
                ->with(['workspace', 'policy'])
                ->whereKey($job->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (in_array($job->status->value, ['succeeded', 'failed', 'cancelled'], true)) {
                return $job;
            }

            $job->forceFill([
                'status' => BackupJobStatus::Failed,
                'status_message' => 'Backup job was rejected before agent execution.',
                'error_message' => $throwable->getMessage(),
                'result' => array_merge($job->result ?? [], $result, [
                    'dispatch_rejected' => true,
                    'dispatch_rejection_reason' => $reason,
                    'dispatch_rejection_meta' => $this->exceptionMeta($throwable),
                ]),
                'failed_at' => now(),
                'last_heartbeat_at' => now(),
            ])->save();

            $job = $this->managedStorageBackups->releaseReservation(
                job: $job,
                reason: $reason,
                metadata: [
                    'job_public_id' => $job->public_id,
                ],
            );

            $this->jobSecretReferences->releaseForJob($job, $reason);

            $this->auditLogService->record(
                event: 'backup_job.dispatch_rejected',
                workspace: $job->workspace,
                auditable: $job,
                metadata: [
                    'job_public_id' => $job->public_id,
                    'backup_policy_id' => $job->backup_policy_id,
                    'reason' => $reason,
                    'error_message' => $throwable->getMessage(),
                    'exception_meta' => $this->exceptionMeta($throwable),
                ],
            );

            return $job->fresh(['policy', 'agent', 'attempts', 'artifacts']);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function exceptionMeta(Throwable $throwable): array
    {
        if (method_exists($throwable, 'meta')) {
            $meta = $throwable->meta();

            return is_array($meta) ? $meta : [];
        }

        return [];
    }
}
