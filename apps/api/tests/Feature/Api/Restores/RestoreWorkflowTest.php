<?php

namespace Tests\Feature\Api\Restores;

use App\Application\Agents\Support\AgentSecretHasher;
use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Backups\Enums\BackupJobStatus;
use App\Domain\Backups\Enums\BackupJobType;
use App\Domain\DatabaseConnections\Enums\DatabaseConnectionDriver;
use App\Domain\Restores\Enums\RestoreJobStatus;
use App\Domain\StorageTargets\Enums\StorageTargetProvider;
use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Models\Agent;
use App\Models\AgentIdentity;
use App\Models\BackupArtifact;
use App\Models\BackupJob;
use App\Models\SecretReference;
use App\Models\StorageTarget;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RestoreWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_operator_can_request_restore_and_admin_can_approve_then_agent_executes_it(): void
    {
        [$operator, $workspace] = $this->createWorkspaceMember(WorkspaceRole::Operator);
        $admin = $this->createWorkspaceMember(WorkspaceRole::Admin, $workspace);
        $agent = $this->createAgent($workspace);
        [$credentialId, $credentialSecret] = $this->createAgentCredential($agent);
        $storageTarget = $this->createStorageTarget($workspace);
        $artifact = $this->createBackupArtifact($workspace, $agent, $storageTarget);

        Sanctum::actingAs($operator);

        $restoreResponse = $this->postJson('/api/v1/workspaces/current/restore-jobs', [
            'backup_artifact_id' => $artifact->public_id,
            'agent_id' => $agent->getKey(),
            'target_name' => 'Fresh staging refresh',
            'target_host' => 'postgres.restore.internal',
            'target_port' => 5432,
            'target_database' => 'restore_app_20260326',
            'maintenance_database' => 'postgres',
            'target_username' => 'restore_admin',
            'target_password' => 'restore-secret',
            'target_ssl_mode' => 'prefer',
            'request_note' => 'Refresh staging from the latest verified snapshot.',
            'confirm_fresh_database' => true,
        ])
            ->assertCreated()
            ->assertJsonPath('data.restore_job.status', RestoreJobStatus::Requested->value)
            ->assertJsonPath('data.restore_job.restore_target.database', 'restore_app_20260326');

        $restoreJobPublicId = $restoreResponse->json('data.restore_job.id');

        $this->postJson("/api/v1/workspaces/current/restore-jobs/{$restoreJobPublicId}/approve")
            ->assertForbidden();

        Sanctum::actingAs($admin);

        $approveResponse = $this->postJson("/api/v1/workspaces/current/restore-jobs/{$restoreJobPublicId}/approve", [
            'approval_note' => 'Approved for isolated staging only.',
        ])
            ->assertOk()
            ->assertJsonPath('data.restore_job.status', RestoreJobStatus::Approved->value)
            ->assertJsonPath('data.restore_job.execution_job.job_type', BackupJobType::RestoreDatabase->value);

        $executionJobPublicId = $approveResponse->json('data.restore_job.execution_job.id');
        $headers = $this->agentHeaders($agent, $credentialId, $credentialSecret);

        $pollResponse = $this->withHeaders($headers)
            ->postJson('/api/v1/agents/jobs/poll', [
                'limit' => 3,
            ])
            ->assertOk()
            ->assertJsonCount(1, 'data.jobs')
            ->assertJsonPath('data.jobs.0.id', $executionJobPublicId)
            ->assertJsonPath('data.jobs.0.job_type', BackupJobType::RestoreDatabase->value)
            ->assertJsonPath('data.jobs.0.payload.artifact.id', $artifact->public_id)
            ->assertJsonPath('data.jobs.0.payload.restore_target.database', 'restore_app_20260326')
            ->assertJsonMissingPath('data.jobs.0.payload.restore_target.password')
            ->assertJsonMissingPath('data.jobs.0.payload.storage_target.access_key')
            ->assertJsonMissingPath('data.jobs.0.payload.storage_target.secret_key')
            ->assertJsonPath('data.jobs.0.payload.secret_reference.schema_version', 1);

        $this->assertNotNull($pollResponse->json('data.jobs.0.payload.secret_reference.expires_at'));

        $this->withHeaders($headers)
            ->postJson("/api/v1/agents/jobs/{$executionJobPublicId}/start")
            ->assertOk()
            ->assertJsonPath('data.job.status', BackupJobStatus::Running->value);

        $this->withHeaders($headers)
            ->postJson("/api/v1/agents/jobs/{$executionJobPublicId}/secrets")
            ->assertOk()
            ->assertJsonPath('data.secrets.restore_target.password', 'restore-secret')
            ->assertJsonPath('data.secrets.storage_target.secret_key', 'storage-secret');

        $this->withHeaders($headers)
            ->postJson("/api/v1/agents/jobs/{$executionJobPublicId}/progress", [
                'progress_percentage' => 55,
                'status_message' => 'Artifact downloaded and verified for restore.',
                'result' => [
                    'step' => 'integrity',
                    'details' => [
                        'verified_checksum_sha256' => str_repeat('a', 64),
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.job.progress_percentage', 55);

        $this->withHeaders($headers)
            ->postJson("/api/v1/agents/jobs/{$executionJobPublicId}/complete", [
                'status_message' => 'Fresh restore database prepared successfully.',
                'result' => [
                    'target_database' => 'restore_app_20260326',
                    'cleanup_status' => 'completed',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.job.status', BackupJobStatus::Succeeded->value);

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/workspaces/current/restore-jobs')
            ->assertOk()
            ->assertJsonCount(1, 'data.restore_jobs')
            ->assertJsonPath('data.restore_jobs.0.status', RestoreJobStatus::Succeeded->value)
            ->assertJsonPath('data.restore_jobs.0.execution_job.id', $executionJobPublicId)
            ->assertJsonPath('data.restore_jobs.0.restore_target.database', 'restore_app_20260326')
            ->assertJsonPath('data.restore_jobs.0.result.target_database', 'restore_app_20260326');

        $this->assertDatabaseHas('restore_jobs', [
            'public_id' => $restoreJobPublicId,
            'status' => RestoreJobStatus::Succeeded->value,
            'progress_percentage' => 100,
        ]);

        $this->assertDatabaseHas('backup_jobs', [
            'public_id' => $executionJobPublicId,
            'job_type' => BackupJobType::RestoreDatabase->value,
            'status' => BackupJobStatus::Succeeded->value,
        ]);

        $rawExecutionPayload = (string) DB::table('backup_jobs')
            ->where('public_id', $executionJobPublicId)
            ->value('payload');
        $rawRestoreRow = json_encode(
            DB::table('restore_jobs')->where('public_id', $restoreJobPublicId)->first(),
            JSON_THROW_ON_ERROR,
        );
        $rawSecretPayload = (string) DB::table('secret_references')
            ->where('backup_job_id', BackupJob::query()->where('public_id', $executionJobPublicId)->value('id'))
            ->value('secret_payload');

        $this->assertStringNotContainsString('restore-secret', $rawExecutionPayload);
        $this->assertStringNotContainsString('storage-secret', $rawExecutionPayload);
        $this->assertStringNotContainsString('restore-secret', $rawRestoreRow);
        $this->assertStringNotContainsString('restore-secret', $rawSecretPayload);
        $this->assertStringNotContainsString('storage-secret', $rawSecretPayload);

        $secretReference = SecretReference::query()
            ->where('backup_job_id', BackupJob::query()->where('public_id', $executionJobPublicId)->value('id'))
            ->first();

        $this->assertNotNull($secretReference);
        $this->assertNotNull($secretReference->released_at);
        $this->assertSame([], $secretReference->secret_payload);

        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'event' => 'restore_job.requested',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'event' => 'restore_job.approved',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'event' => 'restore_job.started',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'event' => 'restore_job.completed',
        ]);
    }

    public function test_viewer_cannot_request_restore_and_admin_can_reject_it(): void
    {
        [$operator, $workspace] = $this->createWorkspaceMember(WorkspaceRole::Operator);
        $viewer = $this->createWorkspaceMember(WorkspaceRole::Viewer, $workspace);
        $admin = $this->createWorkspaceMember(WorkspaceRole::Admin, $workspace);
        $agent = $this->createAgent($workspace);
        $storageTarget = $this->createStorageTarget($workspace);
        $artifact = $this->createBackupArtifact($workspace, $agent, $storageTarget);

        Sanctum::actingAs($viewer);

        $this->postJson('/api/v1/workspaces/current/restore-jobs', [
            'backup_artifact_id' => $artifact->public_id,
            'agent_id' => $agent->getKey(),
            'target_name' => 'Viewer attempt',
            'target_host' => 'postgres.restore.internal',
            'target_port' => 5432,
            'target_database' => 'viewer_restore',
            'maintenance_database' => 'postgres',
            'target_username' => 'restore_admin',
            'target_password' => 'restore-secret',
            'confirm_fresh_database' => true,
        ])->assertForbidden();

        Sanctum::actingAs($operator);

        $restoreResponse = $this->postJson('/api/v1/workspaces/current/restore-jobs', [
            'backup_artifact_id' => $artifact->public_id,
            'agent_id' => $agent->getKey(),
            'target_name' => 'Rejected refresh',
            'target_host' => 'mysql.restore.internal',
            'target_port' => 3306,
            'target_database' => 'restore_reject_01',
            'maintenance_database' => 'mysql',
            'target_username' => 'restore_admin',
            'target_password' => 'restore-secret',
            'request_note' => 'Validation-only request.',
            'confirm_fresh_database' => true,
        ])
            ->assertCreated();

        $restoreJobPublicId = $restoreResponse->json('data.restore_job.id');

        $this->postJson("/api/v1/workspaces/current/restore-jobs/{$restoreJobPublicId}/reject", [
            'reason' => 'Operator cannot self-approve dangerous restore execution.',
        ])->assertForbidden();

        Sanctum::actingAs($admin);

        $this->postJson("/api/v1/workspaces/current/restore-jobs/{$restoreJobPublicId}/reject", [
            'reason' => 'Use a dedicated staging window before running this restore.',
        ])
            ->assertOk()
            ->assertJsonPath('data.restore_job.status', RestoreJobStatus::Rejected->value)
            ->assertJsonPath('data.restore_job.rejection_reason', 'Use a dedicated staging window before running this restore.');

        $this->assertDatabaseHas('restore_jobs', [
            'public_id' => $restoreJobPublicId,
            'status' => RestoreJobStatus::Rejected->value,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'event' => 'restore_job.rejected',
        ]);
    }

    /**
     * @return array{0: User, 1: Workspace}
     */
    private function createWorkspaceMember(WorkspaceRole $role, ?Workspace $workspace = null): array|User
    {
        $user = User::factory()->create();

        if ($workspace === null) {
            $workspace = Workspace::query()->create([
                'name' => 'Restore Workspace',
                'slug' => 'restore-workspace-'.Str::lower(Str::random(6)),
                'created_by' => $user->getKey(),
            ]);
        }

        WorkspaceMember::query()->create([
            'workspace_id' => $workspace->getKey(),
            'user_id' => $user->getKey(),
            'role' => $role,
        ]);

        $user->forceFill([
            'current_workspace_id' => $workspace->getKey(),
        ])->save();

        return func_num_args() === 1 ? [$user, $workspace] : $user;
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
            'name' => 'restore-runner-01',
            'status' => AgentStatus::Active,
            'fingerprint' => 'sha256:restore-agent-001',
            'hostname' => 'restore-runner-01.internal',
            'platform' => 'linux/amd64',
            'version' => '0.1.0',
            'labels' => [
                'environment' => 'staging',
            ],
            'registered_at' => now(),
            'last_seen_at' => now(),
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

    private function createBackupArtifact(Workspace $workspace, Agent $agent, StorageTarget $storageTarget): BackupArtifact
    {
        $job = BackupJob::query()->create([
            'public_id' => (string) Str::ulid(),
            'workspace_id' => $workspace->getKey(),
            'agent_id' => $agent->getKey(),
            'job_type' => BackupJobType::BackupDatabase,
            'status' => BackupJobStatus::Succeeded,
            'progress_percentage' => 100,
            'payload' => [
                'database_connection' => [
                    'driver' => DatabaseConnectionDriver::Postgres->value,
                    'database' => 'backup_app',
                ],
            ],
            'result' => [
                'artifact_count' => 1,
            ],
            'status_message' => 'Backup completed.',
            'queued_at' => now(),
            'started_at' => now()->subMinute(),
            'completed_at' => now(),
        ]);

        return BackupArtifact::query()->create([
            'public_id' => (string) Str::ulid(),
            'workspace_id' => $workspace->getKey(),
            'backup_job_id' => $job->getKey(),
            'agent_id' => $agent->getKey(),
            'storage_target_id' => $storageTarget->getKey(),
            'name' => 'backup_app-20260326.sql.gz.enc',
            'storage_provider' => 'minio',
            'storage_bucket' => $storageTarget->bucket,
            'storage_region' => $storageTarget->region,
            'storage_endpoint' => $storageTarget->endpoint,
            'storage_path' => 'workspace/demo/backups/backup_app-20260326.sql.gz.enc',
            'size_bytes' => 1048576,
            'checksum_sha256' => str_repeat('a', 64),
            'compression_algorithm' => 'gzip',
            'encryption_algorithm' => 'aes-256-ctr',
            'encryption_version' => 'aes-256-ctr-hmac-sha256-v1',
            'metadata' => [
                'database_driver' => DatabaseConnectionDriver::Postgres->value,
                'database_name' => 'backup_app',
            ],
            'uploaded_at' => now()->subMinute(),
        ]);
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
