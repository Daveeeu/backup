<?php

namespace Tests\Feature\Api\Backups;

use App\Application\Agents\Support\AgentSecretHasher;
use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Backups\Enums\BackupJobStatus;
use App\Domain\Backups\Enums\BackupJobType;
use App\Models\Agent;
use App\Models\AgentIdentity;
use App\Models\BackupJob;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class LegacyJobSecretPayloadTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_command_reports_legacy_plaintext_payloads_by_status(): void
    {
        [$workspace, $agent] = $this->createWorkspaceAgentPair();
        $pendingJob = $this->createLegacyBackupJob($workspace, $agent, BackupJobStatus::Pending);
        $failedJob = $this->createLegacyBackupJob($workspace, $agent, BackupJobStatus::Failed);

        BackupJob::query()->create([
            'public_id' => (string) Str::ulid(),
            'workspace_id' => $workspace->getKey(),
            'agent_id' => $agent->getKey(),
            'job_type' => BackupJobType::BackupDatabase,
            'status' => BackupJobStatus::Succeeded,
            'progress_percentage' => 100,
            'payload' => [
                'database_connection' => [
                    'driver' => 'postgres',
                    'database' => 'clean-db',
                ],
            ],
            'queued_at' => now(),
            'completed_at' => now(),
        ]);

        Artisan::call('backup-jobs:audit-legacy-secret-payloads', [
            '--json' => true,
        ]);

        /** @var array<string, mixed> $report */
        $report = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $reportedJobs = collect($report['jobs'])->keyBy('public_id');

        $this->assertSame(3, $report['scanned']);
        $this->assertSame(2, $report['affected']);
        $this->assertSame(1, $report['status_counts']['pending']);
        $this->assertSame(1, $report['status_counts']['failed']);
        $this->assertTrue($reportedJobs->has($pendingJob->public_id));
        $this->assertTrue($reportedJobs->get($pendingJob->public_id)['sanitizable']);
        $this->assertFalse($reportedJobs->get($pendingJob->public_id)['blocked']);
        $this->assertSame(
            ['database_connection.password', 'storage_target.access_key', 'storage_target.secret_key'],
            $reportedJobs->get($pendingJob->public_id)['legacy_fields'],
        );
        $this->assertTrue($reportedJobs->has($failedJob->public_id));
    }

    public function test_sanitize_command_migrates_active_jobs_and_scrubs_terminal_rows(): void
    {
        [$workspace, $agent] = $this->createWorkspaceAgentPair();
        $pendingJob = $this->createLegacyBackupJob($workspace, $agent, BackupJobStatus::Pending);
        $failedJob = $this->createLegacyBackupJob($workspace, $agent, BackupJobStatus::Failed);

        Artisan::call('backup-jobs:sanitize-legacy-secret-payloads', [
            '--json' => true,
        ]);

        /** @var array<string, mixed> $report */
        $report = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $pendingJob->refresh();
        $failedJob->refresh();

        $pendingPayload = $pendingJob->payload ?? [];
        $failedPayload = $failedJob->payload ?? [];

        $this->assertSame(2, $report['affected']);
        $this->assertSame(1, $report['migrated_to_secret_reference']);
        $this->assertSame(2, $report['scrubbed_payloads']);
        $this->assertSame(1, $report['scrubbed_terminal_jobs']);
        $this->assertSame(0, $report['remaining_affected']);

        $this->assertNull(data_get($pendingPayload, 'database_connection.password'));
        $this->assertNull(data_get($pendingPayload, 'storage_target.access_key'));
        $this->assertNull(data_get($pendingPayload, 'storage_target.secret_key'));
        $this->assertIsString(data_get($pendingPayload, 'secret_reference.id'));
        $this->assertSame(1, data_get($pendingPayload, 'secret_reference.schema_version'));

        $this->assertNull(data_get($failedPayload, 'database_connection.password'));
        $this->assertNull(data_get($failedPayload, 'storage_target.access_key'));
        $this->assertNull(data_get($failedPayload, 'storage_target.secret_key'));
        $this->assertNull(data_get($failedPayload, 'secret_reference.id'));

        $this->assertNotNull($pendingJob->secretReference()->first());
        $this->assertNull($failedJob->secretReference()->first());

        $rawPendingPayload = (string) DB::table('backup_jobs')
            ->where('id', $pendingJob->getKey())
            ->value('payload');
        $rawFailedPayload = (string) DB::table('backup_jobs')
            ->where('id', $failedJob->getKey())
            ->value('payload');
        $rawSecretPayload = (string) DB::table('secret_references')
            ->where('backup_job_id', $pendingJob->getKey())
            ->value('secret_payload');

        $this->assertStringNotContainsString('secret-password', $rawPendingPayload);
        $this->assertStringNotContainsString('storage-access', $rawPendingPayload);
        $this->assertStringNotContainsString('storage-secret', $rawPendingPayload);
        $this->assertStringNotContainsString('secret-password', $rawFailedPayload);
        $this->assertStringNotContainsString('storage-secret', $rawFailedPayload);
        $this->assertStringNotContainsString('secret-password', $rawSecretPayload);
        $this->assertStringNotContainsString('storage-secret', $rawSecretPayload);

        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'event' => 'backup_job.legacy_secret_payload_sanitized',
        ]);
    }

    public function test_agent_secret_resolution_rejects_legacy_plaintext_payload_when_disabled(): void
    {
        config()->set('backups.legacy_job_secret_payload_mode', 'disabled');

        [$workspace, $agent] = $this->createWorkspaceAgentPair();
        [$credentialId, $credentialSecret] = $this->createAgentCredential($agent);
        $job = $this->createLegacyBackupJob($workspace, $agent, BackupJobStatus::Running);

        $this->withHeaders($this->agentHeaders($agent, $credentialId, $credentialSecret))
            ->postJson("/api/v1/agents/jobs/{$job->public_id}/secrets")
            ->assertStatus(409)
            ->assertJsonPath('meta.code', 'legacy_job_secret_payload_disabled');

        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'event' => 'backup_job.legacy_secret_payload_resolved',
        ]);
    }

    /**
     * @return array{0: Workspace, 1: Agent}
     */
    private function createWorkspaceAgentPair(): array
    {
        $user = User::factory()->create();
        $workspace = Workspace::query()->create([
            'name' => 'Legacy Secrets Workspace',
            'slug' => 'legacy-secrets-'.Str::lower(Str::random(6)),
            'created_by' => $user->getKey(),
        ]);

        $agent = Agent::query()->create([
            'public_id' => (string) Str::ulid(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'legacy-agent-01',
            'status' => AgentStatus::Active,
            'fingerprint' => 'sha256:legacy-agent-'.Str::lower(Str::random(12)),
            'hostname' => 'legacy-agent-01.internal',
            'platform' => 'linux/amd64',
            'version' => '0.1.0',
            'registered_at' => now(),
            'last_seen_at' => now(),
        ]);

        return [$workspace, $agent];
    }

    private function createLegacyBackupJob(Workspace $workspace, Agent $agent, BackupJobStatus $status): BackupJob
    {
        return BackupJob::query()->create([
            'public_id' => (string) Str::ulid(),
            'workspace_id' => $workspace->getKey(),
            'agent_id' => $agent->getKey(),
            'job_type' => BackupJobType::BackupDatabase,
            'status' => $status,
            'progress_percentage' => $status === BackupJobStatus::Running ? 40 : 0,
            'payload' => [
                'database_connection' => [
                    'driver' => 'postgres',
                    'host' => 'db.example.test',
                    'port' => 5432,
                    'database' => 'legacy_app',
                    'username' => 'backup_user',
                    'password' => 'secret-password',
                ],
                'storage_target' => [
                    'provider' => 's3',
                    'bucket' => 'workspace-backups',
                    'access_key' => 'storage-access',
                    'secret_key' => 'storage-secret',
                ],
            ],
            'queued_at' => now()->subMinutes(2),
            'started_at' => $status === BackupJobStatus::Running ? now()->subMinute() : null,
            'failed_at' => $status === BackupJobStatus::Failed ? now() : null,
            'completed_at' => $status === BackupJobStatus::Succeeded ? now() : null,
            'cancelled_at' => $status === BackupJobStatus::Cancelled ? now() : null,
        ]);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function createAgentCredential(Agent $agent): array
    {
        $credentialId = (string) Str::ulid();
        $credentialSecret = 'agent-secret-'.Str::lower(Str::random(16));

        AgentIdentity::query()->create([
            'public_id' => $credentialId,
            'agent_id' => $agent->getKey(),
            'key_algorithm' => 'ed25519',
            'public_key' => base64_encode(random_bytes(32)),
            'fingerprint' => $agent->fingerprint,
            'credential_hash' => app(AgentSecretHasher::class)->make($credentialSecret),
            'issued_at' => now(),
        ]);

        return [$credentialId, $credentialSecret];
    }

    /**
     * @return array<string, string>
     */
    private function agentHeaders(Agent $agent, string $credentialId, string $credentialSecret): array
    {
        return [
            'Authorization' => 'Bearer '.$credentialSecret,
            'X-Agent-Id' => $agent->public_id,
            'X-Agent-Credential-Id' => $credentialId,
        ];
    }
}
