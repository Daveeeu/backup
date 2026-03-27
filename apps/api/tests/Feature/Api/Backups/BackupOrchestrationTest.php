<?php

namespace Tests\Feature\Api\Backups;

use App\Application\Agents\Support\AgentSecretHasher;
use App\Application\Backups\Actions\EnqueueScheduledBackupPoliciesAction;
use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Backups\Enums\BackupJobStatus;
use App\Domain\Backups\Enums\BackupPolicyScheduleType;
use App\Domain\DatabaseConnections\Enums\DatabaseConnectionDriver;
use App\Domain\StorageAccounting\Enums\StorageMode;
use App\Domain\StorageTargets\Enums\StorageTargetProvider;
use App\Domain\StorageTargets\Enums\StorageTargetSource;
use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Models\Agent;
use App\Models\AgentIdentity;
use App\Models\BackupJob;
use App\Models\BackupPolicy;
use App\Models\DatabaseConnection;
use App\Models\SecretReference;
use App\Models\StorageTarget;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BackupOrchestrationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_operator_can_manage_backup_policies_and_queue_manual_runs(): void
    {
        [$user, $workspace] = $this->createWorkspaceOperator(WorkspaceRole::Operator);
        $databaseConnection = $this->createDatabaseConnection($workspace);
        $storageTarget = $this->createStorageTarget($workspace);
        $agent = $this->createAgent($workspace);

        Sanctum::actingAs($user);

        $createResponse = $this->postJson('/api/v1/workspaces/current/backup-policies', [
            'name' => 'Nightly PostgreSQL',
            'agent_id' => $agent->getKey(),
            'database_connection_id' => $databaseConnection->getKey(),
            'storage_target_id' => $storageTarget->getKey(),
            'backup_type' => 'full',
            'schedule_type' => 'manual',
            'retention_days' => 7,
            'compression_enabled' => true,
            'encryption_enabled' => true,
            'is_active' => true,
        ]);

        $backupPolicyId = $createResponse->json('data.backup_policy.id');

        $createResponse
            ->assertCreated()
            ->assertJsonPath('data.backup_policy.name', 'Nightly PostgreSQL')
            ->assertJsonPath('data.backup_policy.schedule_type', 'manual')
            ->assertJsonPath('data.backup_policy.agent.id', $agent->getKey())
            ->assertJsonPath('data.backup_policy.storage_mode', StorageMode::CustomerManaged->value);

        $this->assertDatabaseHas('backup_policies', [
            'id' => $backupPolicyId,
            'workspace_id' => $workspace->getKey(),
            'agent_id' => $agent->getKey(),
            'retention_days' => 7,
            'encryption_enabled' => true,
        ]);

        $this->putJson("/api/v1/workspaces/current/backup-policies/{$backupPolicyId}", [
            'name' => 'Hourly PostgreSQL',
            'agent_id' => $agent->getKey(),
            'database_connection_id' => $databaseConnection->getKey(),
            'storage_target_id' => $storageTarget->getKey(),
            'backup_type' => 'full',
            'schedule_type' => 'cron',
            'cron_expression' => '0 * * * *',
            'retention_days' => 7,
            'compression_enabled' => true,
            'encryption_enabled' => false,
            'is_active' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.backup_policy.schedule_type', 'cron')
            ->assertJsonPath('data.backup_policy.cron_expression', '0 * * * *');

        $this->postJson("/api/v1/workspaces/current/backup-policies/{$backupPolicyId}/run")
            ->assertCreated()
            ->assertJsonPath('data.backup_job.status', BackupJobStatus::Pending->value)
            ->assertJsonPath('data.backup_job.job_type', 'backup_database');

        $this->getJson('/api/v1/workspaces/current/backup-policies')
            ->assertOk()
            ->assertJsonCount(1, 'data.backup_policies');

        $this->getJson('/api/v1/workspaces/current/backup-jobs')
            ->assertOk()
            ->assertJsonCount(1, 'data.backup_jobs')
            ->assertJsonPath('data.backup_jobs.0.policy.id', $backupPolicyId);

        $this->deleteJson("/api/v1/workspaces/current/backup-policies/{$backupPolicyId}")
            ->assertOk();

        $this->assertDatabaseMissing('backup_policies', [
            'id' => $backupPolicyId,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'actor_id' => $user->getKey(),
            'event' => 'backup_policy.created',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'actor_id' => $user->getKey(),
            'event' => 'backup_job.manually_queued',
        ]);
    }

    public function test_due_cron_policy_dispatches_only_once_per_minute(): void
    {
        [, $workspace] = $this->createWorkspaceOperator(WorkspaceRole::Operator);
        $databaseConnection = $this->createDatabaseConnection($workspace);
        $storageTarget = $this->createStorageTarget($workspace);
        $agent = $this->createAgent($workspace);

        $backupPolicy = BackupPolicy::query()->create([
            'workspace_id' => $workspace->getKey(),
            'agent_id' => $agent->getKey(),
            'database_connection_id' => $databaseConnection->getKey(),
            'storage_target_id' => $storageTarget->getKey(),
            'name' => 'Every minute',
            'backup_type' => 'full',
            'schedule_type' => BackupPolicyScheduleType::Cron,
            'cron_expression' => '* * * * *',
            'retention_days' => 7,
            'compression_enabled' => true,
            'encryption_enabled' => false,
            'is_active' => true,
        ]);

        Carbon::setTestNow('2026-03-25 18:30:00');

        app(EnqueueScheduledBackupPoliciesAction::class)();
        app(EnqueueScheduledBackupPoliciesAction::class)();

        $this->assertDatabaseCount('backup_jobs', 1);

        Carbon::setTestNow();
    }

    public function test_free_plan_limits_active_backup_policies_and_retention_days(): void
    {
        [$user, $workspace] = $this->createWorkspaceOperator(WorkspaceRole::Operator);
        $databaseConnection = $this->createDatabaseConnection($workspace);
        $storageTarget = $this->createStorageTarget($workspace);
        $agent = $this->createAgent($workspace);

        BackupPolicy::query()->create([
            'workspace_id' => $workspace->getKey(),
            'agent_id' => $agent->getKey(),
            'database_connection_id' => $databaseConnection->getKey(),
            'storage_target_id' => $storageTarget->getKey(),
            'name' => 'Policy A',
            'backup_type' => 'full',
            'schedule_type' => 'manual',
            'retention_days' => 7,
            'compression_enabled' => true,
            'encryption_enabled' => false,
            'is_active' => true,
        ]);
        BackupPolicy::query()->create([
            'workspace_id' => $workspace->getKey(),
            'agent_id' => $agent->getKey(),
            'database_connection_id' => $databaseConnection->getKey(),
            'storage_target_id' => $storageTarget->getKey(),
            'name' => 'Policy B',
            'backup_type' => 'full',
            'schedule_type' => 'manual',
            'retention_days' => 7,
            'compression_enabled' => true,
            'encryption_enabled' => false,
            'is_active' => true,
        ]);
        BackupPolicy::query()->create([
            'workspace_id' => $workspace->getKey(),
            'agent_id' => $agent->getKey(),
            'database_connection_id' => $databaseConnection->getKey(),
            'storage_target_id' => $storageTarget->getKey(),
            'name' => 'Policy C',
            'backup_type' => 'full',
            'schedule_type' => 'manual',
            'retention_days' => 7,
            'compression_enabled' => true,
            'encryption_enabled' => false,
            'is_active' => true,
        ]);

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/workspaces/current/backup-policies', [
            'name' => 'Policy overflow',
            'agent_id' => $agent->getKey(),
            'database_connection_id' => $databaseConnection->getKey(),
            'storage_target_id' => $storageTarget->getKey(),
            'backup_type' => 'full',
            'schedule_type' => 'manual',
            'retention_days' => 7,
            'compression_enabled' => true,
            'encryption_enabled' => false,
            'is_active' => true,
        ])
            ->assertStatus(422)
            ->assertJsonPath('meta.code', 'workspace_limit_exceeded')
            ->assertJsonPath('meta.metric', 'active_backup_policies');

        $this->postJson('/api/v1/workspaces/current/backup-policies', [
            'name' => 'Policy draft',
            'agent_id' => $agent->getKey(),
            'database_connection_id' => $databaseConnection->getKey(),
            'storage_target_id' => $storageTarget->getKey(),
            'backup_type' => 'full',
            'schedule_type' => 'manual',
            'retention_days' => 7,
            'compression_enabled' => true,
            'encryption_enabled' => false,
            'is_active' => false,
        ])->assertCreated();

        $this->postJson('/api/v1/workspaces/current/backup-policies', [
            'name' => 'Retention overflow',
            'agent_id' => $agent->getKey(),
            'database_connection_id' => $databaseConnection->getKey(),
            'storage_target_id' => $storageTarget->getKey(),
            'backup_type' => 'full',
            'schedule_type' => 'manual',
            'retention_days' => 14,
            'compression_enabled' => true,
            'encryption_enabled' => false,
            'is_active' => false,
        ])
            ->assertStatus(422)
            ->assertJsonPath('meta.code', 'workspace_limit_exceeded')
            ->assertJsonPath('meta.metric', 'artifact_retention_days')
            ->assertJsonPath('errors.retention_days.0', 'The Free plan allows backup artifact retention up to 7 days. The requested retention was 14 days.');
    }

    public function test_backup_policy_requires_matching_storage_mode_and_entitled_platform_target(): void
    {
        [$user, $workspace] = $this->createWorkspaceOperator(WorkspaceRole::Operator);
        $databaseConnection = $this->createDatabaseConnection($workspace);
        $customerTarget = $this->createStorageTarget($workspace);
        $agent = $this->createAgent($workspace);

        $platformTarget = StorageTarget::query()->create([
            'workspace_id' => $workspace->getKey(),
            'name' => 'Platform-managed storage',
            'source' => StorageTargetSource::PlatformManaged,
            'provider' => StorageTargetProvider::S3,
            'bucket' => 'platform-managed-backups',
            'region' => 'eu-central-1',
            'endpoint' => 'https://managed-storage.example.internal',
            'access_key' => '',
            'secret_key' => '',
            'prefix' => 'managed/workspaces/'.$workspace->getKey(),
            'is_default' => false,
        ]);

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/workspaces/current/backup-policies', [
            'name' => 'Mismatch policy',
            'agent_id' => $agent->getKey(),
            'database_connection_id' => $databaseConnection->getKey(),
            'storage_target_id' => $customerTarget->getKey(),
            'storage_mode' => StorageMode::PlatformManaged->value,
            'backup_type' => 'full',
            'schedule_type' => 'manual',
            'retention_days' => 7,
            'compression_enabled' => true,
            'encryption_enabled' => false,
            'is_active' => false,
        ])
            ->assertStatus(422)
            ->assertJsonPath(
                'errors.storage_mode.0',
                'Select a storage mode that matches the chosen storage target.',
            )
            ->assertJsonPath(
                'errors.storage_target_id.0',
                'The selected storage target does not belong to the chosen storage mode.',
            );

        $this->postJson('/api/v1/workspaces/current/backup-policies', [
            'name' => 'Platform policy',
            'agent_id' => $agent->getKey(),
            'database_connection_id' => $databaseConnection->getKey(),
            'storage_target_id' => $platformTarget->getKey(),
            'storage_mode' => StorageMode::PlatformManaged->value,
            'backup_type' => 'full',
            'schedule_type' => 'manual',
            'retention_days' => 7,
            'compression_enabled' => true,
            'encryption_enabled' => false,
            'is_active' => false,
        ])
            ->assertStatus(422)
            ->assertJsonPath('meta.code', 'workspace_feature_unavailable')
            ->assertJsonPath('meta.feature_key', 'managed_storage_enabled');
    }

    public function test_agent_can_poll_start_progress_and_complete_a_backup_job(): void
    {
        [$user, $workspace] = $this->createWorkspaceOperator(WorkspaceRole::Admin);
        $databaseConnection = $this->createDatabaseConnection($workspace);
        $storageTarget = $this->createStorageTarget($workspace);
        $agent = $this->createAgent($workspace);
        [$credentialId, $credentialSecret] = $this->createAgentCredential($agent);

        $backupPolicy = BackupPolicy::query()->create([
            'workspace_id' => $workspace->getKey(),
            'agent_id' => $agent->getKey(),
            'database_connection_id' => $databaseConnection->getKey(),
            'storage_target_id' => $storageTarget->getKey(),
            'name' => 'Manual workspace backup',
            'backup_type' => 'full',
            'schedule_type' => 'manual',
            'retention_days' => 5,
            'compression_enabled' => true,
            'encryption_enabled' => false,
            'is_active' => true,
        ]);

        Sanctum::actingAs($user);

        $jobResponse = $this->postJson("/api/v1/workspaces/current/backup-policies/{$backupPolicy->getKey()}/run")
            ->assertCreated()
            ->assertJsonPath('data.backup_job.status', BackupJobStatus::Pending->value);

        $jobPublicId = $jobResponse->json('data.backup_job.id');

        $headers = $this->agentHeaders($agent, $credentialId, $credentialSecret);

        $pollResponse = $this->withHeaders($headers)
            ->postJson('/api/v1/agents/jobs/poll', [
                'limit' => 2,
            ])
            ->assertOk()
            ->assertJsonCount(1, 'data.jobs')
            ->assertJsonPath('data.jobs.0.id', $jobPublicId)
            ->assertJsonPath('data.jobs.0.job_type', 'backup_database')
            ->assertJsonMissingPath('data.jobs.0.payload.database_connection.password')
            ->assertJsonMissingPath('data.jobs.0.payload.storage_target.access_key')
            ->assertJsonMissingPath('data.jobs.0.payload.storage_target.secret_key')
            ->assertJsonPath('data.jobs.0.payload.secret_reference.schema_version', 1);

        $this->assertNotNull($pollResponse->json('data.jobs.0.payload.secret_reference.expires_at'));

        $this->withHeaders($headers)
            ->postJson("/api/v1/agents/jobs/{$jobPublicId}/start")
            ->assertOk()
            ->assertJsonPath('data.job.status', BackupJobStatus::Running->value);

        $this->withHeaders($headers)
            ->postJson("/api/v1/agents/jobs/{$jobPublicId}/secrets")
            ->assertOk()
            ->assertJsonPath('data.secrets.database_connection.password', 'secret-password')
            ->assertJsonPath('data.secrets.storage_target.secret_key', 'storage-secret')
            ->assertJsonPath('data.secrets.storage_target.access_key', 'storage-access');

        $this->withHeaders($headers)
            ->postJson("/api/v1/agents/jobs/{$jobPublicId}/progress", [
                'progress_percentage' => 60,
                'status_message' => 'Streaming database dump',
                'result' => [
                    'bytes_written' => 1048576,
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.job.progress_percentage', 60);

        $this->withHeaders($headers)
            ->postJson("/api/v1/agents/jobs/{$jobPublicId}/artifacts", [
                'name' => 'backup_app-20260325.sql.gz',
                'storage_provider' => 'minio',
                'storage_bucket' => 'workspace-backups',
                'storage_region' => 'eu-central-1',
                'storage_endpoint' => 'https://minio.example.internal',
                'storage_path' => 'workspace/demo/backup_app-20260325.sql.gz',
                'size_bytes' => 1048576,
                'checksum_sha256' => str_repeat('a', 64),
                'compression_algorithm' => 'gzip',
                'metadata' => [
                    'content_type' => 'application/gzip',
                ],
                'uploaded_at' => '2026-03-25T18:30:00Z',
            ])
            ->assertCreated()
            ->assertJsonPath('data.artifact.storage_path', 'workspace/demo/backup_app-20260325.sql.gz')
            ->assertJsonPath('data.artifact.size_bytes', 1048576);

        $this->withHeaders($headers)
            ->postJson("/api/v1/agents/jobs/{$jobPublicId}/complete", [
                'status_message' => 'Backup artifact uploaded',
                'result' => [
                    'artifact_count' => 1,
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.job.status', BackupJobStatus::Succeeded->value)
            ->assertJsonPath('data.job.result.artifacts.0.storage_path', 'workspace/demo/backup_app-20260325.sql.gz')
            ->assertJsonPath('data.job.artifacts.0.checksum_sha256', str_repeat('a', 64));

        $this->assertDatabaseHas('backup_jobs', [
            'public_id' => $jobPublicId,
            'agent_id' => $agent->getKey(),
            'status' => BackupJobStatus::Succeeded->value,
            'progress_percentage' => 100,
        ]);

        $rawPayload = (string) DB::table('backup_jobs')
            ->where('public_id', $jobPublicId)
            ->value('payload');
        $rawSecretPayload = (string) DB::table('secret_references')
            ->where('backup_job_id', BackupJob::query()->where('public_id', $jobPublicId)->value('id'))
            ->value('secret_payload');

        $this->assertStringNotContainsString('secret-password', $rawPayload);
        $this->assertStringNotContainsString('storage-secret', $rawPayload);
        $this->assertStringNotContainsString('storage-access', $rawPayload);
        $this->assertStringNotContainsString('secret-password', $rawSecretPayload);
        $this->assertStringNotContainsString('storage-secret', $rawSecretPayload);

        $secretReference = SecretReference::query()
            ->where('backup_job_id', BackupJob::query()->where('public_id', $jobPublicId)->value('id'))
            ->first();

        $this->assertNotNull($secretReference);
        $this->assertNotNull($secretReference->released_at);
        $this->assertSame([], $secretReference->secret_payload);

        $this->assertDatabaseHas('backup_artifacts', [
            'backup_job_id' => BackupJob::query()->where('public_id', $jobPublicId)->value('id'),
            'storage_path' => 'workspace/demo/backup_app-20260325.sql.gz',
            'size_bytes' => 1048576,
        ]);

        $this->assertDatabaseHas('backup_job_attempts', [
            'backup_job_id' => BackupJob::query()->where('public_id', $jobPublicId)->value('id'),
            'agent_id' => $agent->getKey(),
            'status' => BackupJobStatus::Succeeded->value,
            'attempt_number' => 1,
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/workspaces/current/backup-artifacts')
            ->assertOk()
            ->assertJsonCount(1, 'data.backup_artifacts')
            ->assertJsonPath('data.backup_artifacts.0.job.id', $jobPublicId)
            ->assertJsonPath('data.backup_artifacts.0.storage_path', 'workspace/demo/backup_app-20260325.sql.gz');

        $this->assertDatabaseHas('agents', [
            'id' => $agent->getKey(),
            'status' => AgentStatus::Active->value,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'event' => 'backup_job.started',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'event' => 'backup_job.completed',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'event' => 'backup_artifact.registered',
        ]);
    }

    /**
     * @return array{0: User, 1: Workspace}
     */
    private function createWorkspaceOperator(WorkspaceRole $role): array
    {
        $user = User::factory()->create();
        $workspace = Workspace::query()->create([
            'name' => 'Northstar Backup',
            'slug' => 'northstar-backup-'.Str::lower(Str::random(6)),
            'created_by' => $user->getKey(),
        ]);

        WorkspaceMember::query()->create([
            'workspace_id' => $workspace->getKey(),
            'user_id' => $user->getKey(),
            'role' => $role,
        ]);

        $user->forceFill([
            'current_workspace_id' => $workspace->getKey(),
        ])->save();

        return [$user, $workspace];
    }

    private function createDatabaseConnection(Workspace $workspace): DatabaseConnection
    {
        return DatabaseConnection::query()->create([
            'workspace_id' => $workspace->getKey(),
            'name' => 'Primary PostgreSQL',
            'driver' => DatabaseConnectionDriver::Postgres,
            'host' => 'postgres.internal',
            'port' => 5432,
            'database' => 'backup_app',
            'username' => 'backup_user',
            'password' => 'secret-password',
            'ssl_mode' => 'prefer',
        ]);
    }

    private function createStorageTarget(Workspace $workspace): StorageTarget
    {
        return StorageTarget::query()->create([
            'workspace_id' => $workspace->getKey(),
            'name' => 'Workspace MinIO',
            'provider' => StorageTargetProvider::Minio,
            'bucket' => 'workspace-backups',
            'region' => 'eu-central-1',
            'endpoint' => 'https://minio.example.internal',
            'access_key' => 'storage-access',
            'secret_key' => 'storage-secret',
            'prefix' => 'workspace/demo',
            'is_default' => true,
        ]);
    }

    private function createAgent(Workspace $workspace): Agent
    {
        return Agent::query()->create([
            'public_id' => (string) Str::ulid(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'db-runner-01',
            'status' => AgentStatus::Pending,
            'fingerprint' => 'sha256:backup-agent-001',
            'hostname' => 'db-runner-01.internal',
            'platform' => 'linux/amd64',
            'version' => '0.1.0',
            'labels' => [
                'environment' => 'staging',
            ],
            'registered_at' => now(),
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
