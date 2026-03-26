<?php

namespace App\Application\Backups\Actions;

use App\Application\Audit\AuditLogService;
use App\Domain\Backups\Enums\BackupJobStatus;
use App\Models\Agent;
use App\Models\BackupArtifact;
use App\Models\BackupJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class RegisterBackupArtifactAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __invoke(Agent $agent, BackupJob $job, array $attributes): BackupArtifact
    {
        if (in_array($job->status, [BackupJobStatus::Succeeded, BackupJobStatus::Failed, BackupJobStatus::Cancelled], true)) {
            throw new ConflictHttpException('Backup artifacts can only be registered for in-flight jobs.');
        }

        return DB::transaction(function () use ($agent, $job, $attributes): BackupArtifact {
            $artifact = BackupArtifact::query()->firstOrNew([
                'backup_job_id' => $job->getKey(),
                'storage_path' => trim((string) $attributes['storage_path']),
            ]);

            $isCreating = ! $artifact->exists;

            $artifact->fill([
                'public_id' => $artifact->public_id ?: (string) Str::ulid(),
                'workspace_id' => $job->workspace_id,
                'backup_job_id' => $job->getKey(),
                'backup_policy_id' => $job->backup_policy_id,
                'agent_id' => $agent->getKey(),
                'storage_target_id' => data_get($job->payload, 'storage_target.id'),
                'name' => trim((string) $attributes['name']),
                'storage_provider' => trim((string) $attributes['storage_provider']),
                'storage_bucket' => trim((string) $attributes['storage_bucket']),
                'storage_region' => $this->nullableTrim($attributes['storage_region'] ?? null),
                'storage_endpoint' => $this->nullableTrim($attributes['storage_endpoint'] ?? null),
                'storage_path' => trim((string) $attributes['storage_path']),
                'size_bytes' => (int) $attributes['size_bytes'],
                'checksum_sha256' => Str::lower(trim((string) $attributes['checksum_sha256'])),
                'compression_algorithm' => $this->nullableTrim($attributes['compression_algorithm'] ?? null),
                'encryption_algorithm' => $this->nullableTrim($attributes['encryption_algorithm'] ?? null),
                'encryption_version' => $this->nullableTrim($attributes['encryption_version'] ?? null),
                'metadata' => $attributes['metadata'] ?? $artifact->metadata,
                'uploaded_at' => $attributes['uploaded_at'] ?? now(),
            ]);

            $artifact->save();

            $artifact = $artifact->fresh()->load(['job', 'policy', 'agent']);

            $this->auditLogService->record(
                event: $isCreating ? 'backup_artifact.registered' : 'backup_artifact.updated',
                actor: null,
                workspace: $job->workspace,
                auditable: $artifact,
                metadata: [
                    'job_public_id' => $job->public_id,
                    'artifact_public_id' => $artifact->public_id,
                    'storage_path' => $artifact->storage_path,
                    'size_bytes' => $artifact->size_bytes,
                    'agent_public_id' => $agent->public_id,
                ],
            );

            return $artifact;
        });
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value !== '' ? $value : null;
    }
}
