<?php

namespace App\Application\Restores\Actions;

use App\Application\Audit\AuditLogService;
use App\Domain\Restores\Enums\RestoreJobStatus;
use App\Models\RestoreJob;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class RejectRestoreJobAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @param  array{reason: string}  $attributes
     */
    public function __invoke(
        RestoreJob $restoreJob,
        User $actor,
        array $attributes,
        Request $request,
    ): RestoreJob {
        return DB::transaction(function () use ($restoreJob, $actor, $attributes, $request): RestoreJob {
            if ($restoreJob->status !== RestoreJobStatus::Requested) {
                throw new ConflictHttpException('Only requested restore jobs can be rejected.');
            }

            $restoreJob->loadMissing(['workspace', 'agent']);

            $restoreJob->forceFill([
                'status' => RestoreJobStatus::Rejected,
                'rejected_by_id' => $actor->getKey(),
                'rejected_at' => now(),
                'rejection_reason' => $attributes['reason'],
                'status_message' => 'Restore request rejected.',
                'error_message' => $attributes['reason'],
                'log_excerpt' => $this->appendLog($restoreJob->log_excerpt, 'Restore request rejected: '.$attributes['reason']),
            ])->save();

            $this->auditLogService->record(
                event: 'restore_job.rejected',
                actor: $actor,
                workspace: $restoreJob->workspace,
                auditable: $restoreJob,
                metadata: [
                    'restore_job_id' => $restoreJob->public_id,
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
