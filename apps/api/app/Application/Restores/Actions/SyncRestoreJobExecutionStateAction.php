<?php

namespace App\Application\Restores\Actions;

use App\Application\Audit\AuditLogService;
use App\Domain\Restores\Enums\RestoreJobStatus;
use App\Models\Agent;
use App\Models\BackupJob;

class SyncRestoreJobExecutionStateAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function markRunning(BackupJob $job, Agent $agent): void
    {
        $restoreJob = $job->restoreJob;
        if ($restoreJob === null) {
            return;
        }

        $restoreJob->forceFill([
            'status' => RestoreJobStatus::Running,
            'progress_percentage' => max(1, (int) $job->progress_percentage),
            'status_message' => 'Restore execution started on the agent.',
            'started_at' => $restoreJob->started_at ?? now(),
            'error_message' => null,
            'log_excerpt' => $this->appendLog($restoreJob->log_excerpt, 'Restore execution started on the agent.'),
        ])->save();

        $this->auditLogService->record(
            event: 'restore_job.started',
            actor: null,
            workspace: $restoreJob->workspace,
            auditable: $restoreJob,
            metadata: [
                'restore_job_id' => $restoreJob->public_id,
                'execution_job_id' => $job->public_id,
                'agent_public_id' => $agent->public_id,
            ],
        );
    }

    /**
     * @param  array{progress_percentage: int, status_message?: string|null, result?: array<string, mixed>|null}  $attributes
     */
    public function updateProgress(BackupJob $job, array $attributes): void
    {
        $restoreJob = $job->restoreJob;
        if ($restoreJob === null) {
            return;
        }

        $statusMessage = $attributes['status_message'] ?? $restoreJob->status_message ?? 'Restore is running.';
        $result = $attributes['result'] ?? $restoreJob->result;

        $restoreJob->forceFill([
            'status' => RestoreJobStatus::Running,
            'progress_percentage' => (int) $attributes['progress_percentage'],
            'status_message' => $statusMessage,
            'result' => $result,
            'started_at' => $restoreJob->started_at ?? now(),
            'log_excerpt' => $this->appendLog(
                $restoreJob->log_excerpt,
                $this->formatMessage($statusMessage, $result)
            ),
        ])->save();
    }

    /**
     * @param  array{status_message?: string|null, result?: array<string, mixed>|null}  $attributes
     */
    public function complete(BackupJob $job, Agent $agent, array $attributes): void
    {
        $restoreJob = $job->restoreJob;
        if ($restoreJob === null) {
            return;
        }

        $statusMessage = $attributes['status_message'] ?? 'Restore completed successfully.';
        $result = $attributes['result'] ?? $job->result;

        $restoreJob->forceFill([
            'status' => RestoreJobStatus::Succeeded,
            'progress_percentage' => 100,
            'status_message' => $statusMessage,
            'result' => $result,
            'completed_at' => now(),
            'error_message' => null,
            'log_excerpt' => $this->appendLog(
                $restoreJob->log_excerpt,
                $this->formatMessage($statusMessage, $result)
            ),
        ])->save();

        $this->auditLogService->record(
            event: 'restore_job.completed',
            actor: null,
            workspace: $restoreJob->workspace,
            auditable: $restoreJob,
            metadata: [
                'restore_job_id' => $restoreJob->public_id,
                'execution_job_id' => $job->public_id,
                'agent_public_id' => $agent->public_id,
            ],
        );
    }

    /**
     * @param  array{error_message: string, status_message?: string|null, result?: array<string, mixed>|null, retryable?: bool}  $attributes
     */
    public function fail(BackupJob $job, Agent $agent, array $attributes): void
    {
        $restoreJob = $job->restoreJob;
        if ($restoreJob === null) {
            return;
        }

        $statusMessage = $attributes['status_message'] ?? 'Restore execution failed.';
        $result = $attributes['result'] ?? $job->result;

        $restoreJob->forceFill([
            'status' => RestoreJobStatus::Failed,
            'progress_percentage' => min(99, (int) ($job->progress_percentage ?: $restoreJob->progress_percentage)),
            'status_message' => $statusMessage,
            'error_message' => $attributes['error_message'],
            'result' => $result,
            'failed_at' => now(),
            'log_excerpt' => $this->appendLog(
                $restoreJob->log_excerpt,
                $this->formatMessage($statusMessage.' Error: '.$attributes['error_message'], $result)
            ),
        ])->save();

        $this->auditLogService->record(
            event: 'restore_job.failed',
            actor: null,
            workspace: $restoreJob->workspace,
            auditable: $restoreJob,
            metadata: [
                'restore_job_id' => $restoreJob->public_id,
                'execution_job_id' => $job->public_id,
                'agent_public_id' => $agent->public_id,
                'retryable' => (bool) ($attributes['retryable'] ?? false),
            ],
        );
    }

    /**
     * @param  array<string, mixed>|null  $result
     */
    private function formatMessage(string $message, ?array $result): string
    {
        $step = data_get($result, 'step');

        if (! is_string($step) || trim($step) === '') {
            return $message;
        }

        return '['.$step.'] '.$message;
    }

    private function appendLog(?string $current, string $message): string
    {
        $line = now()->toIso8601String().' '.$message;
        $combined = trim($current === null || $current === '' ? $line : $current."\n".$line);

        if (strlen($combined) <= 4000) {
            return $combined;
        }

        return substr($combined, -4000);
    }
}
