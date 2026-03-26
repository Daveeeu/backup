<?php

namespace App\Application\Backups\Actions;

use App\Application\Restores\Actions\SyncRestoreJobExecutionStateAction;
use App\Domain\Backups\Enums\BackupJobStatus;
use App\Models\Agent;
use App\Models\BackupJob;
use App\Models\BackupJobAttempt;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class UpdateBackupJobProgressAction
{
    public function __construct(
        private readonly SyncRestoreJobExecutionStateAction $syncRestoreJobExecutionState,
    ) {}

    /**
     * @param  array{progress_percentage: int, status_message?: string|null, result?: array<string, mixed>|null}  $attributes
     */
    public function __invoke(Agent $agent, BackupJob $job, array $attributes): BackupJob
    {
        return DB::transaction(function () use ($agent, $job, $attributes): BackupJob {
            $attempt = $this->runningAttempt($job, $agent);

            $job->forceFill([
                'status' => BackupJobStatus::Running,
                'progress_percentage' => (int) $attributes['progress_percentage'],
                'status_message' => $attributes['status_message'] ?? $job->status_message,
                'result' => $attributes['result'] ?? $job->result,
                'last_heartbeat_at' => now(),
            ])->save();

            $attempt->forceFill([
                'status' => BackupJobStatus::Running,
                'progress_percentage' => (int) $attributes['progress_percentage'],
                'status_message' => $attributes['status_message'] ?? $attempt->status_message,
                'result' => $attributes['result'] ?? $attempt->result,
                'last_heartbeat_at' => now(),
            ])->save();

            $this->syncRestoreJobExecutionState->updateProgress($job->fresh('restoreJob.workspace'), $attributes);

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
