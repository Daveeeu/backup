<?php

namespace App\Application\Secrets\Services;

use App\Application\Audit\AuditLogService;
use App\Domain\Backups\Enums\BackupJobStatus;
use App\Models\BackupJob;
use App\Models\SecretReference;
use Illuminate\Support\Facades\DB;

class LegacyJobSecretPayloadService
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly JobSecretReferenceService $jobSecretReferences,
        private readonly LegacyJobSecretPayloadInspector $inspector,
    ) {}

    /**
     * @return array{
     *     scanned:int,
     *     affected:int,
     *     sanitizable:int,
     *     blocked:int,
     *     active:int,
     *     terminal:int,
     *     status_counts:array<string,int>,
     *     jobs:list<array{
     *         public_id:string,
     *         status:string,
     *         agent_id:int|null,
     *         has_secret_reference:bool,
     *         sanitizable:bool,
     *         blocked:bool,
     *         legacy_fields:list<string>
     *     }>
     * }
     */
    public function audit(int $chunk = 250): array
    {
        $report = [
            'scanned' => 0,
            'affected' => 0,
            'sanitizable' => 0,
            'blocked' => 0,
            'active' => 0,
            'terminal' => 0,
            'status_counts' => [],
            'jobs' => [],
        ];

        $this->iterateJobs($chunk, function (BackupJob $job, array $payload) use (&$report): void {
            $report['scanned']++;

            if (! $this->inspector->hasSecrets($payload)) {
                return;
            }

            $status = $this->statusValue($job);
            $sanitizable = $this->canSanitizeWithoutBreaking($job);
            $blocked = ! $sanitizable;

            $report['affected']++;
            $report['status_counts'][$status] = ($report['status_counts'][$status] ?? 0) + 1;

            if ($this->isTerminal($job)) {
                $report['terminal']++;
            } else {
                $report['active']++;
            }

            if ($sanitizable) {
                $report['sanitizable']++;
            }

            if ($blocked) {
                $report['blocked']++;
            }

            $report['jobs'][] = [
                'public_id' => $job->public_id,
                'status' => $status,
                'agent_id' => $job->agent_id,
                'has_secret_reference' => $job->secretReference !== null,
                'sanitizable' => $sanitizable,
                'blocked' => $blocked,
                'legacy_fields' => $this->inspector->presentFieldPaths($payload),
            ];
        });

        ksort($report['status_counts']);

        return $report;
    }

    /**
     * @return array{
     *     scanned:int,
     *     affected:int,
     *     migrated_to_secret_reference:int,
     *     reused_existing_secret_reference:int,
     *     scrubbed_payloads:int,
     *     scrubbed_terminal_jobs:int,
     *     blocked:int,
     *     remaining_affected:int,
     *     remaining_status_counts:array<string,int>,
     *     jobs:list<array{
     *         public_id:string,
     *         status:string,
     *         action:string,
     *         legacy_fields:list<string>
     *     }>
     * }
     */
    public function sanitize(int $chunk = 250): array
    {
        $report = [
            'scanned' => 0,
            'affected' => 0,
            'migrated_to_secret_reference' => 0,
            'reused_existing_secret_reference' => 0,
            'scrubbed_payloads' => 0,
            'scrubbed_terminal_jobs' => 0,
            'blocked' => 0,
            'remaining_affected' => 0,
            'remaining_status_counts' => [],
            'jobs' => [],
        ];

        $this->iterateJobs($chunk, function (BackupJob $job, array $payload) use (&$report): void {
            $report['scanned']++;

            if (! $this->inspector->hasSecrets($payload)) {
                return;
            }

            $report['affected']++;

            $outcome = $this->sanitizeJob((int) $job->getKey());
            if (! $outcome['affected']) {
                return;
            }

            if ($outcome['migrated_to_secret_reference']) {
                $report['migrated_to_secret_reference']++;
            }

            if ($outcome['reused_existing_secret_reference']) {
                $report['reused_existing_secret_reference']++;
            }

            if ($outcome['scrubbed_payload']) {
                $report['scrubbed_payloads']++;
            }

            if ($outcome['action'] === 'scrubbed_terminal_job') {
                $report['scrubbed_terminal_jobs']++;
            }

            if ($outcome['action'] === 'blocked_active_job') {
                $report['blocked']++;
            }

            $report['jobs'][] = [
                'public_id' => $outcome['public_id'],
                'status' => $outcome['status'],
                'action' => $outcome['action'],
                'legacy_fields' => $outcome['legacy_fields'],
            ];
        });

        $remaining = $this->audit($chunk);
        $report['remaining_affected'] = $remaining['affected'];
        $report['remaining_status_counts'] = $remaining['status_counts'];

        return $report;
    }

    /**
     * @param  callable(BackupJob, array<string, mixed>): void  $callback
     */
    private function iterateJobs(int $chunk, callable $callback): void
    {
        BackupJob::runWithoutWorkspaceScopeFor('legacy_job_secret_payload_audit', function () use ($chunk, $callback): void {
            BackupJob::query()
                ->with(['secretReference'])
                ->orderBy('id')
                ->chunkById($chunk, function ($jobs) use ($callback): void {
                    foreach ($jobs as $job) {
                        $payload = is_array($job->payload) ? $job->payload : [];
                        $callback($job, $payload);
                    }
                });
        });
    }

    /**
     * @return array{
     *     affected:bool,
     *     public_id:string,
     *     status:string,
     *     action:string,
     *     migrated_to_secret_reference:bool,
     *     reused_existing_secret_reference:bool,
     *     scrubbed_payload:bool,
     *     legacy_fields:list<string>
     * }
     */
    private function sanitizeJob(int $jobId): array
    {
        return BackupJob::runWithoutWorkspaceScopeFor('legacy_job_secret_payload_sanitize', function () use ($jobId): array {
            return DB::transaction(function () use ($jobId): array {
                /** @var BackupJob|null $job */
                $job = BackupJob::query()
                    ->with(['workspace', 'secretReference'])
                    ->lockForUpdate()
                    ->find($jobId);

                if ($job === null) {
                    return [
                        'affected' => false,
                        'public_id' => '',
                        'status' => '',
                        'action' => 'missing',
                        'migrated_to_secret_reference' => false,
                        'reused_existing_secret_reference' => false,
                        'scrubbed_payload' => false,
                        'legacy_fields' => [],
                    ];
                }

                $payload = is_array($job->payload) ? $job->payload : [];
                $legacySecrets = $this->inspector->extractSecrets($payload);
                if ($legacySecrets === []) {
                    return [
                        'affected' => false,
                        'public_id' => $job->public_id,
                        'status' => $this->statusValue($job),
                        'action' => 'already_sanitized',
                        'migrated_to_secret_reference' => false,
                        'reused_existing_secret_reference' => false,
                        'scrubbed_payload' => false,
                        'legacy_fields' => [],
                    ];
                }

                $status = $this->statusValue($job);
                $legacyFields = $this->inspector->presentFieldPaths($payload);
                $reference = $job->secretReference;
                $usableReference = $this->hasUsableReference($job, $reference);
                $migrated = false;
                $reusedReference = false;
                $scrubbedPayload = false;
                $action = 'blocked_active_job';

                if ($usableReference) {
                    $reusedReference = true;
                    $action = 'scrubbed_with_existing_reference';
                } elseif ($this->canCreateReference($job)) {
                    $reference = $this->jobSecretReferences->createForJob(
                        job: $job,
                        secretPayload: $legacySecrets,
                        purpose: 'legacy_job_payload_migration',
                    );
                    $migrated = true;
                    $action = 'migrated_and_scrubbed';
                } elseif ($this->isTerminal($job)) {
                    $action = 'scrubbed_terminal_job';
                }

                if ($action !== 'blocked_active_job') {
                    $sanitized = $this->inspector->sanitizePayload($payload);

                    if ($reference !== null && ! $reference->isReleased()) {
                        $sanitized['secret_reference'] = $this->jobSecretReferences->payloadMetadata($reference);
                    }

                    if ($sanitized !== $payload) {
                        $job->forceFill([
                            'payload' => $sanitized,
                        ])->save();
                        $scrubbedPayload = true;
                    }

                    $this->auditLogService->record(
                        event: 'backup_job.legacy_secret_payload_sanitized',
                        actor: null,
                        workspace: $job->workspace,
                        auditable: $job,
                        metadata: [
                            'job_public_id' => $job->public_id,
                            'status' => $status,
                            'action' => $action,
                            'legacy_fields' => $legacyFields,
                            'migrated_to_secret_reference' => $migrated,
                            'reused_existing_secret_reference' => $reusedReference,
                        ],
                    );
                }

                return [
                    'affected' => true,
                    'public_id' => $job->public_id,
                    'status' => $status,
                    'action' => $action,
                    'migrated_to_secret_reference' => $migrated,
                    'reused_existing_secret_reference' => $reusedReference,
                    'scrubbed_payload' => $scrubbedPayload,
                    'legacy_fields' => $legacyFields,
                ];
            });
        });
    }

    private function canSanitizeWithoutBreaking(BackupJob $job): bool
    {
        return $this->isTerminal($job)
            || $this->hasUsableReference($job, $job->secretReference)
            || $this->canCreateReference($job);
    }

    private function canCreateReference(BackupJob $job): bool
    {
        return ! $this->isTerminal($job)
            && $job->workspace_id !== null
            && $job->agent_id !== null;
    }

    private function hasUsableReference(BackupJob $job, ?SecretReference $reference): bool
    {
        if ($reference === null || $reference->isReleased()) {
            return false;
        }

        if ($job->status === BackupJobStatus::Running && $reference->isExpired()) {
            return false;
        }

        return true;
    }

    private function isTerminal(BackupJob $job): bool
    {
        return in_array($job->status, [
            BackupJobStatus::Succeeded,
            BackupJobStatus::Failed,
            BackupJobStatus::Cancelled,
        ], true);
    }

    private function statusValue(BackupJob $job): string
    {
        return $job->status instanceof BackupJobStatus
            ? $job->status->value
            : (string) $job->status;
    }
}
