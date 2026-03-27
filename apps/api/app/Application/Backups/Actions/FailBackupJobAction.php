<?php

namespace App\Application\Backups\Actions;

use App\Application\Audit\AuditLogService;
use App\Application\Backups\Services\ManagedStorageBackupEligibilityService;
use App\Application\Restores\Actions\SyncRestoreJobExecutionStateAction;
use App\Application\Secrets\Services\JobSecretReferenceService;
use App\Domain\Backups\Enums\BackupJobStatus;
use App\Models\Agent;
use App\Models\BackupJob;
use App\Models\BackupJobAttempt;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class FailBackupJobAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly ManagedStorageBackupEligibilityService $managedStorageBackups,
        private readonly JobSecretReferenceService $jobSecretReferences,
        private readonly SyncRestoreJobExecutionStateAction $syncRestoreJobExecutionState,
    ) {}

    /**
     * @param  array{error_message: string, status_message?: string|null, result?: array<string, mixed>|null, retryable?: bool}  $attributes
     */
    public function __invoke(Agent $agent, BackupJob $job, array $attributes): BackupJob
    {
        return DB::transaction(function () use ($agent, $job, $attributes): BackupJob {
            $attempt = $this->runningAttempt($job, $agent);

            $job->forceFill([
                'status' => BackupJobStatus::Failed,
                'status_message' => $attributes['status_message'] ?? 'Job execution failed.',
                'result' => $attributes['result'] ?? $job->result,
                'failed_at' => now(),
                'last_heartbeat_at' => now(),
                'error_message' => $attributes['error_message'],
            ])->save();

            $attempt->forceFill([
                'status' => BackupJobStatus::Failed,
                'status_message' => $attributes['status_message'] ?? $attempt->status_message,
                'result' => $attributes['result'] ?? $attempt->result,
                'failed_at' => now(),
                'last_heartbeat_at' => now(),
                'error_message' => $attributes['error_message'],
            ])->save();

            $this->auditLogService->record(
                event: 'backup_job.failed',
                actor: null,
                workspace: $job->workspace,
                auditable: $job,
                metadata: [
                    'job_public_id' => $job->public_id,
                    'agent_public_id' => $agent->public_id,
                    'retryable' => (bool) ($attributes['retryable'] ?? false),
                ],
            );

            $this->jobSecretReferences->releaseForJob($job, 'backup_job_failed');

            $job = $this->managedStorageBackups->releaseReservation(
                job: $job,
                reason: 'backup_job_failed',
                metadata: [
                    'retryable' => (bool) ($attributes['retryable'] ?? false),
                ],
            );

            $this->syncRestoreJobExecutionState->fail($job->fresh('restoreJob.workspace'), $agent, $attributes);

            return $job->fresh()->load(['policy', 'agent', 'attempts', 'artifacts']);
        });
    }

    private function runningAttempt(BackupJob $job, Agent $agent): BackupJobAttempt
    {
        return $job->attempts()
            ->where('agent_id', $agent->getKey())
            ->where('status', BackupJobStatus::Running)
            ->latest('attempt_number')
            ->first() ?? throw new ConflictHttpException('Backup job is not currently running.');
    }
}
