<?php

namespace App\Application\Backups\Actions;

use App\Application\Audit\AuditLogService;
use App\Application\Backups\Services\ManagedStorageBackupEligibilityService;
use App\Application\Restores\Actions\SyncRestoreJobExecutionStateAction;
use App\Application\Secrets\Services\JobSecretReferenceService;
use App\Domain\Backups\Enums\BackupJobStatus;
use App\Domain\Backups\Enums\BackupJobType;
use App\Models\Agent;
use App\Models\BackupJob;
use App\Models\BackupJobAttempt;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class CompleteBackupJobAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly ManagedStorageBackupEligibilityService $managedStorageBackups,
        private readonly JobSecretReferenceService $jobSecretReferences,
        private readonly SyncRestoreJobExecutionStateAction $syncRestoreJobExecutionState,
    ) {}

    /**
     * @param  array{status_message?: string|null, result?: array<string, mixed>|null}  $attributes
     */
    public function __invoke(Agent $agent, BackupJob $job, array $attributes): BackupJob
    {
        return DB::transaction(function () use ($agent, $job, $attributes): BackupJob {
            $attempt = $this->runningAttempt($job, $agent);
            $artifacts = $job->artifacts()->orderBy('id')->get();

            if ($job->job_type === BackupJobType::BackupDatabase && $artifacts->isEmpty()) {
                throw new ConflictHttpException('A backup artifact must be registered before completing the job.');
            }

            $result = array_merge(
                $attributes['result'] ?? $job->result ?? [],
                [
                    'artifacts' => $this->artifactSummary($artifacts),
                ],
            );

            $job->forceFill([
                'status' => BackupJobStatus::Succeeded,
                'progress_percentage' => 100,
                'status_message' => $attributes['status_message'] ?? 'Job completed successfully.',
                'result' => $result,
                'completed_at' => now(),
                'last_heartbeat_at' => now(),
                'error_message' => null,
            ])->save();

            $attempt->forceFill([
                'status' => BackupJobStatus::Succeeded,
                'progress_percentage' => 100,
                'status_message' => $attributes['status_message'] ?? $attempt->status_message,
                'result' => $result,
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
                    'artifact_count' => $artifacts->count(),
                ],
            );

            $this->jobSecretReferences->releaseForJob($job, 'backup_job_completed');

            $job = $this->managedStorageBackups->releaseReservation(
                job: $job,
                reason: 'backup_job_completed',
            );

            $this->syncRestoreJobExecutionState->complete($job->fresh('restoreJob.workspace'), $agent, $attributes);

            return $job->fresh()->load(['policy', 'agent', 'attempts', 'artifacts']);
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function artifactSummary(Collection $artifacts): array
    {
        return $artifacts
            ->map(fn ($artifact): array => [
                'id' => $artifact->public_id,
                'name' => $artifact->name,
                'storage_source' => $artifact->storage_source,
                'storage_mode' => $artifact->storage_mode?->value,
                'storage_provider' => $artifact->storage_provider,
                'storage_bucket' => $artifact->storage_bucket,
                'storage_path' => $artifact->storage_path,
                'size_bytes' => $artifact->size_bytes,
                'checksum_sha256' => $artifact->checksum_sha256,
                'compression_algorithm' => $artifact->compression_algorithm,
                'encryption_algorithm' => $artifact->encryption_algorithm,
                'encryption_version' => $artifact->encryption_version,
                'uploaded_at' => $artifact->uploaded_at?->toIso8601String(),
            ])
            ->values()
            ->all();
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
