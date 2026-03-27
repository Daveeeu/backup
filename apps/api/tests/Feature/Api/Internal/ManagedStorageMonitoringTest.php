<?php

namespace Tests\Feature\Api\Internal;

use App\Application\Backups\Services\BackupArtifactPurgeService;
use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Backups\Enums\BackupJobStatus;
use App\Domain\Backups\Enums\BackupJobType;
use App\Domain\DatabaseConnections\Enums\DatabaseConnectionDriver;
use App\Domain\StorageAccounting\Enums\StorageMode;
use App\Domain\StorageTargets\Enums\StorageTargetProvider;
use App\Domain\StorageTargets\Enums\StorageTargetSource;
use App\Domain\Subscriptions\Enums\PlanFeatureKey;
use App\Domain\Subscriptions\Enums\WorkspaceSubscriptionStatus;
use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Models\Agent;
use App\Models\BackupArtifact;
use App\Models\BackupJob;
use App\Models\DatabaseConnection;
use App\Models\LegalDocument;
use App\Models\Plan;
use App\Models\StorageTarget;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Models\WorkspaceSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ManagedStorageMonitoringTest extends TestCase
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

    public function test_internal_monitoring_endpoints_require_platform_scope(): void
    {
        [$user] = $this->createWorkspaceUser('Customer Workspace');

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/internal/managed-storage/overview')
            ->assertForbidden()
            ->assertJsonPath('message', 'Internal platform access is required for this endpoint.');
    }

    public function test_platform_admin_can_monitor_managed_storage_compliance_usage_and_purge_state(): void
    {
        Queue::fake();

        $admin = User::factory()->platformAdmin()->create();
        [$acceptedUser, $acceptedWorkspace] = $this->createWorkspaceUser('Accepted Workspace');
        [$pendingUser, $pendingWorkspace] = $this->createWorkspaceUser('Pending Workspace');

        $this->assignPlan($acceptedWorkspace, 'pro', [
            'managed_storage_quota_gb' => 1,
        ]);
        $this->assignPlan($pendingWorkspace, 'pro', [
            'managed_storage_quota_gb' => 1,
        ]);

        Sanctum::actingAs($acceptedUser);

        $this->postJson('/api/v1/workspaces/current/legal-acceptances', [
            'feature_key' => PlanFeatureKey::ManagedStorageEnabled->value,
            'accepted_document_version_ids' => $this->requiredManagedStorageVersionIds(),
            'confirmed' => true,
        ])->assertOk();

        $storageTarget = StorageTarget::query()
            ->where('workspace_id', $acceptedWorkspace->getKey())
            ->where('source', StorageTargetSource::PlatformManaged->value)
            ->firstOrFail();
        $artifact = $this->createManagedArtifact($acceptedWorkspace, 900 * 1024 * 1024, null, $storageTarget);
        $artifact->forceFill([
            'retention_expires_at' => now()->subDay(),
            'purge_scheduled_at' => now()->subDay(),
        ])->save();

        app(BackupArtifactPurgeService::class)->queueArtifactPurge(
            artifactId: $artifact->getKey(),
            reason: 'retention_expired',
            trigger: 'automatic',
        );

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/internal/managed-storage/overview')
            ->assertOk()
            ->assertJsonPath('data.overview.stats.monitored_workspaces', 2)
            ->assertJsonPath('data.overview.stats.pending_acceptance_workspaces', 0)
            ->assertJsonPath('data.overview.acceptance_summary.totals.accepted_workspaces', 1)
            ->assertJsonPath('data.overview.acceptance_summary.totals.missing_workspaces', 1)
            ->assertJsonPath('data.overview.workspaces.0.workspace.name', 'Accepted Workspace')
            ->assertJsonPath('data.overview.workspaces.0.managed_storage.usage_state', 'warning');

        $this->getJson('/api/v1/internal/managed-storage/workspaces?acceptance_status=missing')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.workspaces.0.workspace.name', 'Pending Workspace')
            ->assertJsonPath('data.workspaces.0.legal.status', 'missing');

        $this->getJson('/api/v1/internal/managed-storage/expiring-artifacts?window_days=7')
            ->assertOk()
            ->assertJsonPath('data.summary.expiring_artifact_count', 1)
            ->assertJsonPath('data.summary.expired_artifact_count', 1)
            ->assertJsonPath('data.artifacts.0.workspace.name', 'Accepted Workspace');

        $this->getJson('/api/v1/internal/managed-storage/purge-queue')
            ->assertOk()
            ->assertJsonPath('data.summary.queued_artifact_count', 1)
            ->assertJsonPath('data.summary.failed_artifact_count', 0)
            ->assertJsonPath('data.artifacts.0.purge.status', 'queued');

        $this->getJson('/api/v1/internal/managed-storage/audit-summary?days=30')
            ->assertOk()
            ->assertJsonPath('data.summary.total_events', 6)
            ->assertJsonPath('data.summary.event_breakdown.0.event', 'legal_document.accepted');
    }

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
    private function createWorkspaceUser(string $workspaceName): array
    {
        $user = User::factory()->create();
        $workspace = Workspace::query()->create([
            'name' => $workspaceName,
            'slug' => Str::slug($workspaceName).'-'.Str::lower(Str::random(6)),
            'created_by' => $user->getKey(),
            'settings' => [
                'default_storage_mode' => StorageMode::CustomerManaged->value,
            ],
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

    private function createAgent(Workspace $workspace): Agent
    {
        $suffix = Str::lower(Str::random(8));

        return Agent::query()->create([
            'public_id' => (string) Str::ulid(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'ops-runner',
            'status' => AgentStatus::Active,
            'fingerprint' => 'sha256:managed-storage-admin-'.$suffix,
            'hostname' => 'managed-admin-'.$suffix.'.internal',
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

    private function createManagedArtifact(
        Workspace $workspace,
        int $sizeBytes,
        ?Agent $agent = null,
        ?StorageTarget $storageTarget = null,
    ): BackupArtifact {
        $agent ??= $this->createAgent($workspace);
        $storageTarget ??= $this->createManagedStorageTarget($workspace);
        $databaseConnection = $this->createDatabaseConnection($workspace);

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
                'database_connection' => [
                    'id' => $databaseConnection->getKey(),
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

    /**
     * @return list<int>
     */
    private function requiredManagedStorageVersionIds(): array
    {
        return LegalDocument::query()
            ->with('currentPublishedVersion')
            ->where('required_for_feature', PlanFeatureKey::ManagedStorageEnabled->value)
            ->get()
            ->map(fn (LegalDocument $document): ?int => $document->currentPublishedVersion?->getKey())
            ->filter()
            ->values()
            ->all();
    }
}
