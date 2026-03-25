<?php

namespace App\Application\Backups\Actions;

use App\Application\Audit\AuditLogService;
use App\Domain\Backups\Enums\BackupJobStatus;
use App\Models\Agent;
use App\Models\BackupJob;
use App\Models\BackupJobAttempt;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class CompleteBackupJobAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @param  array{status_message?: string|null, result?: array<string, mixed>|null}  $attributes
     */
    public function __invoke(Agent $agent, BackupJob $job, array $attributes): BackupJob
    {
        return DB::transaction(function () use ($agent, $job, $attributes): BackupJob {
            $attempt = $this->runningAttempt($job, $agent);

            $job->forceFill([
                'status' => BackupJobStatus::Succeeded,
                'progress_percentage' => 100,
                'status_message' => $attributes['status_message'] ?? 'Job completed successfully.',
                'result' => $attributes['result'] ?? $job->result,
                'completed_at' => now(),
                'last_heartbeat_at' => now(),
                'error_message' => null,
            ])->save();

            $attempt->forceFill([
                'status' => BackupJobStatus::Succeeded,
                'progress_percentage' => 100,
                'status_message' => $attributes['status_message'] ?? $attempt->status_message,
                'result' => $attributes['result'] ?? $attempt->result,
                'completed_at' => now(),
                'last_heartbeat_at' => now(),
                'error_message' => null,
            ])->save();

            $this->auditLogService->record(
                event: 'backup_job.completed',
                actor: null,
                workspace: $job->workspace,
                auditable: $job,
                metadata: [
                    'job_public_id' => $job->public_id,
                    'agent_public_id' => $agent->public_id,
                ],
            );

            return $job->fresh()->load(['policy', 'agent', 'attempts']);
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
