<?php

namespace App\Application\Restores\Actions;

use App\Application\Audit\AuditLogService;
use App\Domain\Restores\Enums\RestoreJobStatus;
use App\Models\BackupArtifact;
use App\Models\RestoreJob;
use App\Models\RestoreTarget;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class RequestRestoreJobAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __invoke(
        Workspace $workspace,
        User $actor,
        array $attributes,
        Request $request,
    ): RestoreJob {
        return DB::transaction(function () use ($workspace, $actor, $attributes, $request): RestoreJob {
            /** @var BackupArtifact $artifact */
            $artifact = $workspace->backupArtifacts()
                ->with(['storageTarget', 'agent', 'job'])
                ->where('public_id', $attributes['backup_artifact_id'])
                ->firstOrFail();

            if ($artifact->storageTarget === null) {
                throw new ConflictHttpException('The selected backup artifact is missing its source storage target.');
            }

            $agent = $workspace->agents()->findOrFail($attributes['agent_id']);
            $driver = $this->artifactDriver($artifact);

            $restoreTarget = RestoreTarget::query()->create([
                'public_id' => (string) Str::ulid(),
                'workspace_id' => $workspace->getKey(),
                'agent_id' => $agent->getKey(),
                'name' => $attributes['target_name'],
                'driver' => $driver,
                'host' => $attributes['target_host'],
                'port' => (int) $attributes['target_port'],
                'maintenance_database' => $attributes['maintenance_database'] ?: $this->defaultMaintenanceDatabase($driver),
                'database' => $attributes['target_database'],
                'username' => $attributes['target_username'],
                'password' => $attributes['target_password'],
                'ssl_mode' => $attributes['target_ssl_mode'] ?? null,
                'overwrite_existing' => false,
                'metadata' => [
                    'source_artifact_id' => $artifact->public_id,
                    'requested_by' => $actor->getKey(),
                ],
            ]);

            $restoreJob = RestoreJob::query()->create([
                'public_id' => (string) Str::ulid(),
                'workspace_id' => $workspace->getKey(),
                'backup_artifact_id' => $artifact->getKey(),
                'restore_target_id' => $restoreTarget->getKey(),
                'agent_id' => $agent->getKey(),
                'requested_by_id' => $actor->getKey(),
                'status' => RestoreJobStatus::Requested,
                'progress_percentage' => 0,
                'target_mode' => 'create_database',
                'overwrite_existing' => false,
                'request_note' => $attributes['request_note'] ?? null,
                'status_message' => 'Restore request submitted and waiting for approval.',
                'requested_at' => now(),
                'log_excerpt' => $this->appendLog(null, 'Restore request created and awaiting approval.'),
            ]);

            $this->auditLogService->record(
                event: 'restore_job.requested',
                actor: $actor,
                workspace: $workspace,
                auditable: $restoreJob,
                metadata: [
                    'restore_job_id' => $restoreJob->public_id,
                    'backup_artifact_id' => $artifact->public_id,
                    'agent_public_id' => $agent->public_id,
                    'target_driver' => $driver,
                    'target_database' => $restoreTarget->database,
                ],
                request: $request,
            );

            return $restoreJob->fresh()->load($this->relations());
        });
    }

    private function artifactDriver(BackupArtifact $artifact): string
    {
        $driver = data_get($artifact->metadata, 'database_driver');

        if (! is_string($driver) || trim($driver) === '') {
            $driver = data_get($artifact->job?->payload, 'database_connection.driver');
        }

        $driver = strtolower(trim((string) $driver));

        if (! in_array($driver, ['postgres', 'mysql'], true)) {
            throw new ConflictHttpException('Only PostgreSQL and MySQL backup artifacts can be restored.');
        }

        return $driver;
    }

    private function defaultMaintenanceDatabase(string $driver): string
    {
        return $driver === 'mysql' ? 'mysql' : 'postgres';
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
