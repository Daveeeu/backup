<?php

namespace Tests\Feature\Api\Subscriptions;

use App\Application\StorageTargets\Support\PlatformManagedStorageService;
use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Backups\Enums\BackupJobStatus;
use App\Domain\Backups\Enums\BackupJobType;
use App\Domain\DatabaseConnections\Enums\DatabaseConnectionDriver;
use App\Domain\StorageAccounting\Enums\StorageMode;
use App\Domain\StorageTargets\Enums\StorageTargetProvider;
use App\Domain\StorageTargets\Enums\StorageTargetSource;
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
use App\Models\WorkspaceLegalAcceptance;
use App\Models\WorkspaceMember;
use App\Models\WorkspaceSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ManagedStorageSubscriptionStateTest extends TestCase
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

    public function test_trialing_subscription_keeps_managed_storage_available(): void
    {
        [$user, $workspace] = $this->createWorkspaceUser();
        $this->assignPlan($workspace, Plan::CODE_BUSINESS, WorkspaceSubscriptionStatus::Trialing);
        $this->acceptManagedStorageTerms($workspace, $user);
        app(PlatformManagedStorageService::class)->ensureWorkspaceStorageTarget($workspace);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/workspaces/current/subscription-summary')
            ->assertOk()
            ->assertJsonPath('data.summary.plan.code', Plan::CODE_BUSINESS)
            ->assertJsonPath('data.summary.plan.features.priority_support_placeholder', true)
            ->assertJsonPath('data.summary.subscription.status', WorkspaceSubscriptionStatus::Trialing->value)
            ->assertJsonPath('data.summary.subscription.managed_storage_write_access', true)
            ->assertJsonPath('data.summary.managed_storage.plan_feature_enabled', true)
            ->assertJsonPath('data.summary.managed_storage.available', true)
            ->assertJsonPath('data.summary.managed_storage.ready', true)
            ->assertJsonPath('data.summary.managed_storage.subscription_allows_writes', true)
            ->assertJsonPath('data.summary.managed_storage.degradation.active', false)
            ->assertJsonPath('data.summary.available_features.0', 'managed_storage_enabled');
    }

    public function test_past_due_subscription_blocks_new_managed_storage_usage_and_surfaces_degradation(): void
    {
        $this->assertManagedStorageBlockedBySubscription(
            WorkspaceSubscriptionStatus::PastDue,
            'subscription_past_due',
        );
    }

    public function test_canceled_subscription_blocks_new_managed_storage_usage_and_surfaces_degradation(): void
    {
        $this->assertManagedStorageBlockedBySubscription(
            WorkspaceSubscriptionStatus::Canceled,
            'subscription_canceled',
        );
    }

    public function test_expired_subscription_blocks_new_managed_storage_usage_and_surfaces_degradation(): void
    {
        $this->assertManagedStorageBlockedBySubscription(
            WorkspaceSubscriptionStatus::Expired,
            'subscription_expired',
        );
    }

    public function test_existing_platform_managed_artifacts_remain_visible_when_subscription_expires(): void
    {
        [$user, $workspace] = $this->createWorkspaceUser();
        $this->assignPlan($workspace, Plan::CODE_PRO);
        $this->acceptManagedStorageTerms($workspace, $user);

        $artifact = $this->createManagedArtifact($workspace, 256 * 1024 * 1024);

        $workspace->currentSubscription()->update([
            'status' => WorkspaceSubscriptionStatus::Expired,
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/workspaces/current/subscription-summary')
            ->assertOk()
            ->assertJsonPath('data.summary.subscription.status', WorkspaceSubscriptionStatus::Expired->value)
            ->assertJsonPath('data.summary.managed_storage.available', false)
            ->assertJsonPath('data.summary.managed_storage.usage_bytes', $artifact->size_bytes)
            ->assertJsonPath('data.summary.managed_storage.artifact_count', 1)
            ->assertJsonPath('data.summary.managed_storage.degradation.active', true)
            ->assertJsonPath('data.summary.managed_storage.degradation.mode', 'read_only_existing_artifacts')
            ->assertJsonPath('data.summary.managed_storage.degradation.allows_existing_artifacts', true)
            ->assertJsonPath('data.summary.managed_storage.degradation.allows_new_backups', false);
    }

    private function assertManagedStorageBlockedBySubscription(
        WorkspaceSubscriptionStatus $status,
        string $expectedReason,
    ): void {
        [$user, $workspace] = $this->createWorkspaceUser();
        $this->assignPlan($workspace, Plan::CODE_PRO, $status);
        $this->acceptManagedStorageTerms($workspace, $user);
        app(PlatformManagedStorageService::class)->ensureWorkspaceStorageTarget($workspace);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/workspaces/current/subscription-summary')
            ->assertOk()
            ->assertJsonPath('data.summary.subscription.status', $status->value)
            ->assertJsonPath('data.summary.managed_storage.plan_feature_enabled', true)
            ->assertJsonPath('data.summary.managed_storage.available', false)
            ->assertJsonPath('data.summary.managed_storage.ready', false)
            ->assertJsonPath('data.summary.managed_storage.subscription_allows_writes', false)
            ->assertJsonPath('data.summary.managed_storage.degradation.active', true)
            ->assertJsonPath('data.summary.managed_storage.degradation.reason', $expectedReason);

        $this->getJson('/api/v1/workspaces/current/storage-mode-availability')
            ->assertOk()
            ->assertJsonPath('data.availability.modes.platform_managed.available', false)
            ->assertJsonPath('data.availability.modes.platform_managed.blocked_reason', $expectedReason);

        $this->putJson('/api/v1/workspaces/current/storage-mode-preference', [
            'storage_mode' => StorageMode::PlatformManaged->value,
        ])
            ->assertStatus(422)
            ->assertJsonPath('meta.code', 'workspace_feature_unavailable')
            ->assertJsonPath('meta.reason', $expectedReason)
            ->assertJsonPath('meta.subscription_status', $status->value)
            ->assertJsonPath('meta.degradation_mode', 'read_only_existing_artifacts')
            ->assertJsonPath('meta.allows_new_backups', false);
    }

    private function assignPlan(
        Workspace $workspace,
        string $planCode,
        WorkspaceSubscriptionStatus $status = WorkspaceSubscriptionStatus::Active,
    ): void {
        $plan = Plan::query()->where('code', $planCode)->firstOrFail();

        WorkspaceSubscription::query()->create([
            'workspace_id' => $workspace->getKey(),
            'plan_id' => $plan->getKey(),
            'status' => $status,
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
            'name' => 'Managed Storage Status Workspace',
            'slug' => 'managed-storage-status-'.Str::lower(Str::random(6)),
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
            ->where('required_for_feature', 'managed_storage_enabled')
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

    private function createManagedArtifact(Workspace $workspace, int $sizeBytes): BackupArtifact
    {
        $agent = Agent::query()->create([
            'public_id' => (string) Str::ulid(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'status-runner',
            'status' => AgentStatus::Active,
            'fingerprint' => 'sha256:status-agent-'.Str::lower(Str::random(8)),
            'hostname' => 'status-runner.internal',
            'platform' => 'linux/amd64',
            'version' => '0.1.0',
            'labels' => [],
            'registered_at' => now(),
        ]);

        $databaseConnection = DatabaseConnection::query()->create([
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

        $storageTarget = StorageTarget::query()->firstOrCreate(
            [
                'workspace_id' => $workspace->getKey(),
                'source' => StorageTargetSource::PlatformManaged->value,
            ],
            [
                'name' => 'Platform-managed storage',
                'provider' => StorageTargetProvider::S3,
                'bucket' => 'platform-managed-backups',
                'region' => 'eu-central-1',
                'endpoint' => 'https://managed-storage.example.test',
                'access_key' => '',
                'secret_key' => '',
                'prefix' => 'managed/workspaces/'.$workspace->getKey(),
                'is_default' => true,
            ],
        );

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
                    'driver' => $databaseConnection->driver->value,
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
            'agent_id' => $agent->getKey(),
            'storage_target_id' => $storageTarget->getKey(),
            'name' => 'managed-backup.sql.gz.enc',
            'storage_source' => StorageTargetSource::PlatformManaged->value,
            'storage_provider' => StorageTargetProvider::S3->value,
            'storage_bucket' => 'platform-managed-backups',
            'storage_region' => 'eu-central-1',
            'storage_endpoint' => 'https://managed-storage.example.test',
            'storage_path' => 'managed/workspaces/'.$workspace->getKey().'/managed-backup.sql.gz.enc',
            'storage_mode' => StorageMode::PlatformManaged,
            'size_bytes' => $sizeBytes,
            'checksum_sha256' => str_repeat('e', 64),
            'compression_algorithm' => 'gzip',
            'retention_expires_at' => now()->addDays(7),
            'uploaded_at' => now(),
        ]);
    }
}
