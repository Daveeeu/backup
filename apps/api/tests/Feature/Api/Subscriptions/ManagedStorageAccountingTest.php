<?php

namespace Tests\Feature\Api\Subscriptions;

use App\Application\Agents\Support\AgentSecretHasher;
use App\Application\StorageAccounting\Services\StorageAccountingService;
use App\Application\StorageTargets\Support\PlatformManagedStorageService;
use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Backups\Enums\BackupJobStatus;
use App\Domain\Backups\Enums\BackupJobType;
use App\Domain\DatabaseConnections\Enums\DatabaseConnectionDriver;
use App\Domain\Subscriptions\Enums\PlanFeatureKey;
use App\Domain\StorageAccounting\Enums\StorageMode;
use App\Domain\StorageAccounting\Enums\StorageUsageEventType;
use App\Domain\StorageTargets\Enums\StorageTargetProvider;
use App\Domain\StorageTargets\Enums\StorageTargetSource;
use App\Domain\Subscriptions\Enums\WorkspaceSubscriptionStatus;
use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Models\Agent;
use App\Models\BackupArtifact;
use App\Models\BackupJob;
use App\Models\BackupPolicy;
use App\Models\DatabaseConnection;
use App\Models\LegalDocument;
use App\Models\Plan;
use App\Models\StorageTarget;
use App\Models\User;
use App\Models\Workspace;
use App\Models\AgentIdentity;
use App\Models\WorkspaceLegalAcceptance;
use App\Models\WorkspaceMember;
use App\Models\WorkspaceStorageUsage;
use App\Models\WorkspaceSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use Tests\TestCase;

class ManagedStorageAccountingTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'managed-storage.provider' => 's3',
            'managed-storage.bucket' => 'platform-managed-backups',
            'managed-storage.region' => 'eu-central-1',
            'managed-storage.endpoint' => 'https://managed-storage.example.test',
            'managed-storage.access_key_id' => 'managed-access',
            'managed-storage.secret_access_key' => 'managed-secret',
            'managed-storage.use_path_style_endpoint' => true,
            'managed-storage.prefix' => 'managed',
        ]);
    }

    public function test_platform_managed_artifact_registration_updates_workspace_usage_and_summary(): void
    {
        [$user, $workspace] = $this->createWorkspaceUser();
        $this->assignPlan($workspace, 'pro', [
            'managed_storage_quota_gb' => 5,
        ]);

        $artifact = $this->createManagedArtifact($workspace, 512 * 1024 * 1024);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/workspaces/current/storage-usage-summary')
            ->assertOk()
            ->assertJsonPath('data.summary.platform_managed.storage_mode', StorageMode::PlatformManaged->value)
            ->assertJsonPath('data.summary.platform_managed.total_quota_bytes', 5 * 1024 * 1024 * 1024)
            ->assertJsonPath('data.summary.platform_managed.used_bytes', $artifact->size_bytes)
            ->assertJsonPath('data.summary.platform_managed.remaining_bytes', (5 * 1024 * 1024 * 1024) - $artifact->size_bytes)
            ->assertJsonPath('data.summary.platform_managed.artifact_count', 1)
            ->assertJsonPath('data.summary.platform_managed.deleted_bytes', 0)
            ->assertJsonPath('data.summary.totals.artifact_count', 1);

        $this->assertDatabaseHas('workspace_storage_usages', [
            'workspace_id' => $workspace->getKey(),
            'storage_mode' => StorageMode::PlatformManaged->value,
            'used_bytes' => $artifact->size_bytes,
            'deleted_bytes' => 0,
            'artifact_count' => 1,
            'deleted_artifact_count' => 0,
        ]);

        $this->assertDatabaseHas('storage_usage_events', [
            'workspace_id' => $workspace->getKey(),
            'backup_artifact_id' => $artifact->getKey(),
            'storage_mode' => StorageMode::PlatformManaged->value,
            'event_type' => StorageUsageEventType::ArtifactRegistered->value,
            'delta_used_bytes' => $artifact->size_bytes,
            'resulting_used_bytes' => $artifact->size_bytes,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'event' => 'managed_storage.usage_recorded',
        ]);
    }

    public function test_platform_managed_artifact_deletion_releases_active_usage_and_tracks_deleted_bytes(): void
    {
        [, $workspace] = $this->createWorkspaceUser();
        $this->assignPlan($workspace, 'pro', [
            'managed_storage_quota_gb' => 2,
        ]);

        $artifact = $this->createManagedArtifact($workspace, 256 * 1024 * 1024);

        $artifact->forceFill([
            'deletion_reason' => 'retention_expired',
        ])->save();
        $artifact->delete();

        $this->assertSoftDeleted('backup_artifacts', [
            'id' => $artifact->getKey(),
        ]);

        $this->assertDatabaseHas('workspace_storage_usages', [
            'workspace_id' => $workspace->getKey(),
            'storage_mode' => StorageMode::PlatformManaged->value,
            'used_bytes' => 0,
            'deleted_bytes' => $artifact->size_bytes,
            'artifact_count' => 0,
            'deleted_artifact_count' => 1,
        ]);

        $this->assertDatabaseHas('storage_usage_events', [
            'workspace_id' => $workspace->getKey(),
            'backup_artifact_id' => $artifact->getKey(),
            'storage_mode' => StorageMode::PlatformManaged->value,
            'event_type' => StorageUsageEventType::ArtifactDeleted->value,
            'delta_used_bytes' => -1 * $artifact->size_bytes,
            'delta_deleted_bytes' => $artifact->size_bytes,
            'resulting_used_bytes' => 0,
            'resulting_deleted_bytes' => $artifact->size_bytes,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'event' => 'managed_storage.usage_released',
        ]);
    }

    public function test_recalculate_workspace_usage_repairs_drifted_usage_totals(): void
    {
        [, $workspace] = $this->createWorkspaceUser();
        $this->assignPlan($workspace, 'pro', [
            'managed_storage_quota_gb' => 3,
        ]);

        $this->createManagedArtifact($workspace, 120 * 1024 * 1024);
        $this->createManagedArtifact($workspace, 380 * 1024 * 1024);

        $usage = WorkspaceStorageUsage::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('storage_mode', StorageMode::PlatformManaged->value)
            ->firstOrFail();

        $usage->forceFill([
            'used_bytes' => 1,
            'deleted_bytes' => 2,
            'artifact_count' => 99,
            'deleted_artifact_count' => 77,
        ])->save();

        $recalculated = app(StorageAccountingService::class)->recalculateWorkspaceUsage($workspace, StorageMode::PlatformManaged);

        $this->assertSame(500 * 1024 * 1024, $recalculated->used_bytes);
        $this->assertSame(0, $recalculated->deleted_bytes);
        $this->assertSame(2, $recalculated->artifact_count);
        $this->assertSame(0, $recalculated->deleted_artifact_count);
        $this->assertNotNull($recalculated->last_recalculated_at);

        $this->assertDatabaseHas('storage_usage_events', [
            'workspace_id' => $workspace->getKey(),
            'storage_mode' => StorageMode::PlatformManaged->value,
            'event_type' => StorageUsageEventType::UsageRecalculated->value,
            'resulting_used_bytes' => 500 * 1024 * 1024,
            'resulting_artifact_count' => 2,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'event' => 'managed_storage.usage_recalculated',
        ]);
    }

    public function test_manual_backup_queue_is_blocked_when_managed_storage_quota_is_exhausted(): void
    {
        [$user, $workspace] = $this->createWorkspaceUser();
        $this->assignPlan($workspace, 'pro', [
            'managed_storage_quota_gb' => 1,
        ]);
        $this->acceptManagedStorageTerms($workspace, $user);

        $agent = $this->createAgent($workspace);
        $databaseConnection = $this->createDatabaseConnection($workspace);
        $storageTarget = $this->createManagedStorageTarget($workspace);

        $backupPolicy = BackupPolicy::query()->create([
            'workspace_id' => $workspace->getKey(),
            'agent_id' => $agent->getKey(),
            'database_connection_id' => $databaseConnection->getKey(),
            'storage_target_id' => $storageTarget->getKey(),
            'name' => 'Quota-bound managed backup',
            'backup_type' => 'full',
            'schedule_type' => 'manual',
            'retention_days' => 7,
            'compression_enabled' => true,
            'encryption_enabled' => true,
            'is_active' => true,
        ]);

        $this->createManagedArtifact($workspace, 1024 * 1024 * 1024, $agent, $storageTarget);

        Sanctum::actingAs($user);

        $this->postJson("/api/v1/workspaces/current/backup-policies/{$backupPolicy->getKey()}/run")
            ->assertStatus(422)
            ->assertJsonPath('meta.code', 'workspace_limit_exceeded')
            ->assertJsonPath('meta.metric', 'managed_storage_quota_gb')
            ->assertJsonPath('meta.storage_source', StorageTargetSource::PlatformManaged->value)
            ->assertJsonPath('meta.storage_mode', StorageMode::PlatformManaged->value);

        $this->assertSame(0, BackupJob::query()->where('backup_policy_id', $backupPolicy->getKey())->count());
    }

    public function test_managed_storage_reservations_block_additional_backup_queueing_before_upload(): void
    {
        config([
            'backups.managed_storage_reservation_default_bytes' => 768 * 1024 * 1024,
        ]);

        [$user, $workspace] = $this->createWorkspaceUser();
        $this->assignPlan($workspace, 'pro', [
            'managed_storage_quota_gb' => 1,
        ]);
        $this->acceptManagedStorageTerms($workspace, $user);

        $agent = $this->createAgent($workspace);
        $databaseConnection = $this->createDatabaseConnection($workspace);
        $storageTarget = $this->createManagedStorageTarget($workspace);
        $backupPolicy = $this->createManagedBackupPolicy($workspace, $agent, $databaseConnection, $storageTarget, 'Reserved backup');

        Sanctum::actingAs($user);

        $this->postJson("/api/v1/workspaces/current/backup-policies/{$backupPolicy->getKey()}/run")
            ->assertCreated()
            ->assertJsonPath('data.backup_job.managed_storage_reserved_bytes', 768 * 1024 * 1024);

        $this->postJson("/api/v1/workspaces/current/backup-policies/{$backupPolicy->getKey()}/run")
            ->assertStatus(422)
            ->assertJsonPath('meta.code', 'workspace_limit_exceeded')
            ->assertJsonPath('meta.metric', 'managed_storage_quota_gb')
            ->assertJsonPath('meta.reservation_bytes', 768 * 1024 * 1024);

        $this->assertDatabaseHas('workspace_storage_usages', [
            'workspace_id' => $workspace->getKey(),
            'storage_mode' => StorageMode::PlatformManaged->value,
            'used_bytes' => 0,
            'reserved_bytes' => 768 * 1024 * 1024,
            'artifact_count' => 0,
            'reserved_artifact_count' => 1,
        ]);

        $this->assertDatabaseHas('storage_usage_events', [
            'workspace_id' => $workspace->getKey(),
            'storage_mode' => StorageMode::PlatformManaged->value,
            'event_type' => StorageUsageEventType::ReservationCreated->value,
            'delta_reserved_bytes' => 768 * 1024 * 1024,
            'resulting_reserved_bytes' => 768 * 1024 * 1024,
        ]);
    }

    public function test_agent_poll_rejects_invalidated_managed_storage_jobs_and_releases_reservations(): void
    {
        config([
            'backups.managed_storage_reservation_default_bytes' => 512 * 1024 * 1024,
        ]);

        [$user, $workspace] = $this->createWorkspaceUser();
        $this->assignPlan($workspace, 'pro', [
            'managed_storage_quota_gb' => 2,
        ]);
        $this->acceptManagedStorageTerms($workspace, $user);

        $agent = $this->createAgent($workspace);
        $databaseConnection = $this->createDatabaseConnection($workspace);
        $storageTarget = $this->createManagedStorageTarget($workspace);
        $backupPolicy = $this->createManagedBackupPolicy($workspace, $agent, $databaseConnection, $storageTarget, 'Dispatch preflight');

        Sanctum::actingAs($user);

        $runResponse = $this->postJson("/api/v1/workspaces/current/backup-policies/{$backupPolicy->getKey()}/run")
            ->assertCreated();

        $jobId = (string) $runResponse->json('data.backup_job.id');

        $this->assertDatabaseHas('workspace_storage_usages', [
            'workspace_id' => $workspace->getKey(),
            'storage_mode' => StorageMode::PlatformManaged->value,
            'reserved_bytes' => 512 * 1024 * 1024,
            'reserved_artifact_count' => 1,
        ]);

        WorkspaceLegalAcceptance::query()
            ->where('workspace_id', $workspace->getKey())
            ->delete();

        [$credentialId, $credentialSecret] = $this->createAgentCredential($agent);

        $this->withHeaders($this->agentHeaders($agent, $credentialId, $credentialSecret))
            ->postJson('/api/v1/agents/jobs/poll', [
                'limit' => 5,
            ])
            ->assertOk()
            ->assertJsonCount(0, 'data.jobs');

        $this->assertDatabaseHas('backup_jobs', [
            'public_id' => $jobId,
            'status' => BackupJobStatus::Failed->value,
        ]);

        $this->assertDatabaseHas('workspace_storage_usages', [
            'workspace_id' => $workspace->getKey(),
            'storage_mode' => StorageMode::PlatformManaged->value,
            'reserved_bytes' => 0,
            'reserved_artifact_count' => 0,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'event' => 'backup_job.dispatch_rejected',
        ]);
    }

    public function test_artifact_registration_releases_failed_reservation_when_final_size_exceeds_reserved_capacity(): void
    {
        config([
            'backups.managed_storage_reservation_default_bytes' => 512 * 1024 * 1024,
        ]);

        [$user, $workspace] = $this->createWorkspaceUser();
        $this->assignPlan($workspace, 'pro', [
            'managed_storage_quota_gb' => 1,
        ]);
        $this->acceptManagedStorageTerms($workspace, $user);

        $agent = $this->createAgent($workspace);
        $databaseConnection = $this->createDatabaseConnection($workspace);
        $storageTarget = $this->createManagedStorageTarget($workspace);
        $backupPolicy = $this->createManagedBackupPolicy($workspace, $agent, $databaseConnection, $storageTarget, 'Registration guard');

        Sanctum::actingAs($user);

        $firstRun = $this->postJson("/api/v1/workspaces/current/backup-policies/{$backupPolicy->getKey()}/run")
            ->assertCreated();
        $secondRun = $this->postJson("/api/v1/workspaces/current/backup-policies/{$backupPolicy->getKey()}/run")
            ->assertCreated();

        $firstJobId = (string) $firstRun->json('data.backup_job.id');
        $secondJobId = (string) $secondRun->json('data.backup_job.id');
        $storagePath = 'managed/workspaces/'.$workspace->getKey().'/quota-reject.sql.gz.enc';

        $this->mock(PlatformManagedStorageService::class, function (MockInterface $mock) use ($storagePath): void {
            $mock->shouldReceive('isConfigured')->andReturn(true);
            $mock->shouldReceive('deleteObject')
                ->once()
                ->with($storagePath);
        });

        [$credentialId, $credentialSecret] = $this->createAgentCredential($agent);

        $this->withHeaders($this->agentHeaders($agent, $credentialId, $credentialSecret))
            ->postJson("/api/v1/agents/jobs/{$firstJobId}/artifacts", [
                'name' => 'quota-reject.sql.gz.enc',
                'storage_provider' => 's3',
                'storage_bucket' => 'platform-managed-backups',
                'storage_region' => 'eu-central-1',
                'storage_endpoint' => 'https://managed-storage.example.test',
                'storage_path' => $storagePath,
                'size_bytes' => 700 * 1024 * 1024,
                'checksum_sha256' => str_repeat('d', 64),
                'compression_algorithm' => 'gzip',
                'uploaded_at' => now()->toIso8601String(),
            ])
            ->assertStatus(422)
            ->assertJsonPath('meta.code', 'workspace_limit_exceeded')
            ->assertJsonPath('meta.additional_required_bytes', 188 * 1024 * 1024);

        $this->assertNotNull(
            BackupJob::query()
                ->where('public_id', $firstJobId)
                ->value('managed_storage_reservation_released_at'),
        );
        $this->assertDatabaseHas('backup_jobs', [
            'public_id' => $secondJobId,
            'managed_storage_reservation_released_at' => null,
        ]);

        $this->assertDatabaseHas('workspace_storage_usages', [
            'workspace_id' => $workspace->getKey(),
            'storage_mode' => StorageMode::PlatformManaged->value,
            'used_bytes' => 0,
            'reserved_bytes' => 512 * 1024 * 1024,
            'reserved_artifact_count' => 1,
        ]);

        $this->assertDatabaseHas('storage_usage_events', [
            'workspace_id' => $workspace->getKey(),
            'storage_mode' => StorageMode::PlatformManaged->value,
            'event_type' => StorageUsageEventType::ReservationReleased->value,
            'delta_reserved_bytes' => -1 * (512 * 1024 * 1024),
        ]);
    }

    /**
     * @param  array<string, int|bool|string|null>  $limitOverrides
     */
    private function assignPlan(Workspace $workspace, string $planCode, array $limitOverrides = []): void
    {
        $plan = Plan::query()->where('code', $planCode)->firstOrFail();

        $plan->forceFill([
            'features' => array_merge($plan->features ?? [], [
                'managed_storage_enabled' => in_array($planCode, ['pro', 'enterprise'], true),
            ]),
            'limits' => array_merge($plan->limits ?? [], $limitOverrides),
        ])->save();

        WorkspaceSubscription::query()->create([
            'workspace_id' => $workspace->getKey(),
            'plan_id' => $plan->getKey(),
            'status' => WorkspaceSubscriptionStatus::Active,
            'current_period_start' => now(),
            'current_period_end' => now()->addMonth(),
        ]);
    }

    /**
     * @return array{0: User, 1: Workspace}
     */
    private function createWorkspaceUser(): array
    {
        $user = User::factory()->create();
        $workspace = Workspace::query()->create([
            'name' => 'Managed Storage Accounting',
            'slug' => 'managed-storage-accounting-'.Str::lower(Str::random(6)),
            'created_by' => $user->getKey(),
        ]);

        WorkspaceMember::query()->create([
            'workspace_id' => $workspace->getKey(),
            'user_id' => $user->getKey(),
            'role' => WorkspaceRole::Admin,
        ]);

        $user->forceFill([
            'current_workspace_id' => $workspace->getKey(),
        ])->save();

        return [$user, $workspace];
    }

    private function acceptManagedStorageTerms(Workspace $workspace, User $user): void
    {
        LegalDocument::query()
            ->with('currentPublishedVersion')
            ->where('required_for_feature', PlanFeatureKey::ManagedStorageEnabled->value)
            ->get()
            ->each(function (LegalDocument $document) use ($workspace, $user): void {
                if ($document->currentPublishedVersion === null) {
                    return;
                }

                WorkspaceLegalAcceptance::query()->create([
                    'workspace_id' => $workspace->getKey(),
                    'user_id' => $user->getKey(),
                    'legal_document_id' => $document->getKey(),
                    'legal_document_version_id' => $document->currentPublishedVersion->getKey(),
                    'accepted_at' => now(),
                ]);
            });
    }

    private function createManagedStorageTarget(Workspace $workspace): StorageTarget
    {
        return StorageTarget::query()->create([
            'workspace_id' => $workspace->getKey(),
            'name' => 'Platform-managed storage',
            'source' => StorageTargetSource::PlatformManaged,
            'provider' => StorageTargetProvider::S3,
            'bucket' => 'platform-managed-backups',
            'region' => 'eu-central-1',
            'endpoint' => 'https://managed-storage.example.test',
            'access_key' => '',
            'secret_key' => '',
            'prefix' => 'managed/workspaces/'.$workspace->getKey(),
            'is_default' => true,
        ]);
    }

    private function createManagedBackupPolicy(
        Workspace $workspace,
        Agent $agent,
        DatabaseConnection $databaseConnection,
        StorageTarget $storageTarget,
        string $name,
    ): BackupPolicy {
        return BackupPolicy::query()->create([
            'workspace_id' => $workspace->getKey(),
            'agent_id' => $agent->getKey(),
            'database_connection_id' => $databaseConnection->getKey(),
            'storage_target_id' => $storageTarget->getKey(),
            'name' => $name,
            'backup_type' => 'full',
            'schedule_type' => 'manual',
            'retention_days' => 7,
            'compression_enabled' => true,
            'encryption_enabled' => true,
            'is_active' => true,
        ]);
    }

    private function createAgent(Workspace $workspace): Agent
    {
        $suffix = Str::lower(Str::random(8));

        return Agent::query()->create([
            'public_id' => (string) Str::ulid(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'managed-usage-runner',
            'status' => AgentStatus::Pending,
            'fingerprint' => 'sha256:managed-storage-accounting-agent-'.$suffix,
            'hostname' => 'managed-runner-'.$suffix.'.internal',
            'platform' => 'linux/amd64',
            'version' => '0.1.0',
            'labels' => [],
            'registered_at' => now(),
        ]);
    }

    private function createDatabaseConnection(Workspace $workspace): DatabaseConnection
    {
        return DatabaseConnection::query()->create([
            'workspace_id' => $workspace->getKey(),
            'name' => 'Managed PostgreSQL',
            'driver' => DatabaseConnectionDriver::Postgres,
            'host' => 'postgres.internal',
            'port' => 5432,
            'database' => 'managed_backup',
            'username' => 'backup_user',
            'password' => 'secret-password',
            'ssl_mode' => 'prefer',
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

    private function createManagedArtifact(
        Workspace $workspace,
        int $sizeBytes,
        ?Agent $agent = null,
        ?StorageTarget $storageTarget = null,
    ): BackupArtifact {
        $agent ??= $this->createAgent($workspace);
        $storageTarget ??= $this->createManagedStorageTarget($workspace);

        $job = BackupJob::query()->create([
            'public_id' => (string) Str::ulid(),
            'workspace_id' => $workspace->getKey(),
            'agent_id' => $agent->getKey(),
            'job_type' => BackupJobType::BackupDatabase,
            'status' => BackupJobStatus::Succeeded,
            'progress_percentage' => 100,
            'payload' => [
                'policy' => [
                    'retention_days' => 7,
                ],
                'storage_target' => [
                    'id' => $storageTarget->getKey(),
                    'source' => StorageTargetSource::PlatformManaged->value,
                ],
            ],
            'queued_at' => now(),
            'completed_at' => now(),
        ]);

        return BackupArtifact::query()->create([
            'public_id' => (string) Str::ulid(),
            'workspace_id' => $workspace->getKey(),
            'backup_job_id' => $job->getKey(),
            'backup_policy_id' => null,
            'agent_id' => $agent->getKey(),
            'storage_target_id' => $storageTarget->getKey(),
            'name' => 'managed-backup.sql.gz.enc',
            'storage_source' => StorageTargetSource::PlatformManaged->value,
            'storage_mode' => StorageMode::PlatformManaged->value,
            'storage_provider' => StorageTargetProvider::S3->value,
            'storage_bucket' => 'platform-managed-backups',
            'storage_region' => 'eu-central-1',
            'storage_endpoint' => 'https://managed-storage.example.test',
            'storage_path' => 'managed/workspaces/'.$workspace->getKey().'/'.Str::lower(Str::random(8)).'.sql.gz.enc',
            'size_bytes' => $sizeBytes,
            'checksum_sha256' => hash('sha256', (string) Str::uuid()),
            'compression_algorithm' => 'gzip',
            'encryption_algorithm' => 'aes-256-gcm',
            'encryption_version' => 'v1',
            'metadata' => [
                'created_by_test' => true,
            ],
            'uploaded_at' => now(),
            'retention_expires_at' => now()->addDays(7),
            'purge_scheduled_at' => now()->addDays(7),
        ]);
    }
}
