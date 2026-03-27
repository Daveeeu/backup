<?php

namespace App\Application\Secrets\Services;

use App\Application\Audit\AuditLogService;
use App\Application\Secrets\Exceptions\JobSecretUnavailableException;
use App\Domain\Backups\Enums\BackupJobStatus;
use App\Models\Agent;
use App\Models\BackupJob;
use App\Models\SecretReference;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class JobSecretReferenceService
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @param  array<string, mixed>  $secretPayload
     */
    public function createForJob(
        BackupJob $job,
        array $secretPayload,
        string $purpose = 'job_execution_credentials',
    ): SecretReference {
        /** @var SecretReference $reference */
        $reference = $job->secretReference()->firstOrNew();

        $reference->forceFill([
            'public_id' => $reference->public_id ?: (string) Str::ulid(),
            'workspace_id' => $job->workspace_id,
            'agent_id' => $job->agent_id,
            'backup_job_id' => $job->getKey(),
            'purpose' => $purpose,
            'schema_version' => 1,
            'secret_payload' => $secretPayload,
            'expires_at' => now()->addMinutes($this->ttlMinutes()),
            'last_accessed_at' => null,
            'access_count' => 0,
            'released_at' => null,
        ])->save();

        $this->auditLogService->record(
            event: 'backup_job.secret_reference_created',
            actor: null,
            workspace: $job->workspace,
            auditable: $job,
            metadata: [
                'job_public_id' => $job->public_id,
                'secret_reference_id' => $reference->public_id,
                'purpose' => $purpose,
            ],
        );

        return $reference->fresh();
    }

    public function activateForExecution(BackupJob $job): ?SecretReference
    {
        $reference = $job->secretReference;
        if ($reference === null || $reference->isReleased()) {
            return $reference;
        }

        $reference->forceFill([
            'expires_at' => now()->addMinutes($this->ttlMinutes()),
        ])->save();

        return $reference->fresh();
    }

    /**
     * @return array<string, mixed>
     */
    public function resolveForAgent(BackupJob $job, Agent $agent): array
    {
        if ($job->status !== BackupJobStatus::Running) {
            throw new JobSecretUnavailableException(
                codeValue: 'job_secret_not_active',
                message: 'The job secret reference can only be resolved while the job is running.',
                statusCode: Response::HTTP_CONFLICT,
            );
        }

        $reference = $job->secretReference;

        if ($reference === null) {
            return $this->legacySecretsFromPayload($job->payload ?? []);
        }

        if ((int) $reference->agent_id !== (int) $agent->getKey()) {
            throw new JobSecretUnavailableException(
                codeValue: 'job_secret_unavailable',
                message: 'The job secret reference does not belong to the authenticated agent.',
                statusCode: Response::HTTP_FORBIDDEN,
            );
        }

        if ($reference->isReleased()) {
            throw new JobSecretUnavailableException(
                codeValue: 'job_secret_released',
                message: 'The job secret reference was already released.',
                statusCode: Response::HTTP_GONE,
            );
        }

        if ($reference->expires_at === null) {
            throw new JobSecretUnavailableException(
                codeValue: 'job_secret_not_active',
                message: 'The job secret reference is not active for execution.',
                statusCode: Response::HTTP_CONFLICT,
            );
        }

        if ($reference->isExpired()) {
            throw new JobSecretUnavailableException(
                codeValue: 'job_secret_expired',
                message: 'The job secret reference expired before the agent could resolve it.',
                statusCode: Response::HTTP_GONE,
            );
        }

        $reference->forceFill([
            'last_accessed_at' => now(),
            'access_count' => (int) $reference->access_count + 1,
        ])->save();

        return is_array($reference->secret_payload) ? $reference->secret_payload : [];
    }

    public function releaseForJob(BackupJob $job, string $reason = 'job_finished'): void
    {
        $reference = $job->secretReference;
        if ($reference === null || $reference->isReleased()) {
            return;
        }

        $reference->forceFill([
            'secret_payload' => [],
            'released_at' => now(),
            'expires_at' => Carbon::now(),
        ])->save();

        $this->auditLogService->record(
            event: 'backup_job.secret_reference_released',
            actor: null,
            workspace: $job->workspace,
            auditable: $job,
            metadata: [
                'job_public_id' => $job->public_id,
                'secret_reference_id' => $reference->public_id,
                'reason' => $reason,
            ],
        );
    }

    /**
     * @return array{id: string, schema_version: int, expires_at: string|null}
     */
    public function payloadMetadata(SecretReference $reference): array
    {
        return [
            'id' => $reference->public_id,
            'schema_version' => (int) $reference->schema_version,
            'expires_at' => $reference->expires_at?->toIso8601String(),
        ];
    }

    public function pruneExpired(int $chunk = 250): int
    {
        $deleted = 0;
        $threshold = now()->subMinutes($this->pruneAfterMinutes());

        SecretReference::query()
            ->where(function ($query) use ($threshold): void {
                $query->whereNotNull('released_at')
                    ->where('released_at', '<=', $threshold)
                    ->orWhere(function ($expired): void {
                        $expired->whereNotNull('expires_at')
                            ->where('expires_at', '<=', now());
                    });
            })
            ->orderBy('id')
            ->chunkById($chunk, function ($references) use (&$deleted): void {
                foreach ($references as $reference) {
                    $reference->delete();
                    $deleted++;
                }
            });

        return $deleted;
    }

    private function ttlMinutes(): int
    {
        return max(5, (int) config('backups.job_secret_ttl_minutes', 60));
    }

    private function pruneAfterMinutes(): int
    {
        return max(5, (int) config('backups.job_secret_prune_after_minutes', 1440));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function legacySecretsFromPayload(array $payload): array
    {
        $secrets = [];

        $databasePassword = data_get($payload, 'database_connection.password');
        if (is_string($databasePassword) && trim($databasePassword) !== '') {
            $secrets['database_connection'] = [
                'password' => $databasePassword,
            ];
        }

        $storageAccessKey = data_get($payload, 'storage_target.access_key');
        $storageSecretKey = data_get($payload, 'storage_target.secret_key');
        if ((is_string($storageAccessKey) && trim($storageAccessKey) !== '') || (is_string($storageSecretKey) && trim($storageSecretKey) !== '')) {
            $secrets['storage_target'] = array_filter([
                'access_key' => is_string($storageAccessKey) ? $storageAccessKey : null,
                'secret_key' => is_string($storageSecretKey) ? $storageSecretKey : null,
            ], static fn (mixed $value): bool => is_string($value) && trim($value) !== '');
        }

        $restorePassword = data_get($payload, 'restore_target.password');
        if (is_string($restorePassword) && trim($restorePassword) !== '') {
            $secrets['restore_target'] = [
                'password' => $restorePassword,
            ];
        }

        return $secrets;
    }
}
