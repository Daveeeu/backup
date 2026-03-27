<?php

namespace App\Application\Backups\Actions;

use App\Application\Audit\AuditLogService;
use App\Application\Restores\Actions\SyncRestoreJobExecutionStateAction;
use App\Application\Secrets\Services\JobSecretReferenceService;
use App\Domain\Backups\Enums\BackupJobStatus;
use App\Models\Agent;
use App\Models\BackupJob;
use App\Models\BackupJobAttempt;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class MarkBackupJobStartedAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly JobSecretReferenceService $jobSecretReferences,
        private readonly SyncRestoreJobExecutionStateAction $syncRestoreJobExecutionState,
    ) {}

    public function __invoke(Agent $agent, BackupJob $job): BackupJob
    {
        return DB::transaction(function () use ($agent, $job): BackupJob {
            if (in_array($job->status, [BackupJobStatus::Succeeded, BackupJobStatus::Failed, BackupJobStatus::Cancelled], true)) {
                throw new ConflictHttpException('Backup job cannot be started in its current state.');
            }

            $attempt = $job->attempts()
                ->where('status', BackupJobStatus::Running)
                ->latest('attempt_number')
                ->first();

            if ($attempt === null) {
                $attempt = BackupJobAttempt::query()->create([
                    'backup_job_id' => $job->getKey(),
                    'agent_id' => $agent->getKey(),
                    'attempt_number' => $job->attempts()->max('attempt_number') + 1,
                    'status' => BackupJobStatus::Running,
                    'progress_percentage' => 0,
                    'started_at' => now(),
                    'last_heartbeat_at' => now(),
                ]);
            }

            $job->forceFill([
                'status' => BackupJobStatus::Running,
                'started_at' => $job->started_at ?? now(),
                'last_heartbeat_at' => now(),
                'status_message' => 'Job execution started.',
            ])->save();

            $reference = $this->jobSecretReferences->activateForExecution($job->fresh('secretReference'));

            if ($reference !== null) {
                $payload = is_array($job->payload) ? $job->payload : [];
                $payload['secret_reference'] = $this->jobSecretReferences->payloadMetadata($reference);
                $job->forceFill([
                    'payload' => $payload,
                ])->save();
            }

            $this->auditLogService->record(
                event: 'backup_job.started',
                actor: null,
                workspace: $job->workspace,
                auditable: $job,
                metadata: [
                    'job_public_id' => $job->public_id,
                    'attempt_id' => $attempt->getKey(),
                    'agent_public_id' => $agent->public_id,
                ],
            );

            $this->syncRestoreJobExecutionState->markRunning($job->fresh('restoreJob.workspace'), $agent);

            return $job->fresh()->load(['policy', 'agent', 'attempts', 'artifacts']);
        });
    }
}
