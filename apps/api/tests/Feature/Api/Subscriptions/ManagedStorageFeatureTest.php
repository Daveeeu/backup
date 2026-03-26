<?php

namespace Tests\Feature\Api\Subscriptions;

use App\Application\Agents\Support\AgentSecretHasher;
use App\Application\StorageTargets\Support\PlatformManagedStorageService;
use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Backups\Enums\BackupJobStatus;
use App\Domain\Backups\Enums\BackupJobType;
use App\Domain\StorageTargets\Enums\StorageTargetProvider;
use App\Domain\StorageTargets\Enums\StorageTargetSource;
use App\Domain\Subscriptions\Enums\WorkspaceSubscriptionStatus;
use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Models\Agent;
use App\Models\AgentIdentity;
use App\Models\BackupJob;
use App\Models\Plan;
use App\Models\StorageTarget;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceFeatureConsent;
use App\Models\WorkspaceMember;
use App\Models\WorkspaceSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use Tests\TestCase;

class ManagedStorageFeatureTest extends TestCase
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
            'managed-storage.terms.version' => '2026-03-managed-storage-v1',
            'managed-storage.terms.document_uri' => 'https://example.test/legal/managed-storage-v1',
        ]);
    }

    public function test_subscription_summary_marks_managed_storage_as_unavailable_on_free_plan(): void
    {
        [$user] = $this->createWorkspaceUser(WorkspaceRole::Admin);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/workspaces/current/subscription-summary')
            ->assertOk()
            ->assertJsonPath('data.summary.plan.code', Plan::CODE_FREE)
            ->assertJsonPath('data.summary.managed_storage.available', false)
            ->assertJsonPath('data.summary.managed_storage.configured', true)
            ->assertJsonPath('data.summary.managed_storage.ready', false)
            ->assertJsonPath('data.summary.managed_storage.quota_gb', 0)
            ->assertJsonPath('data.summary.managed_storage.terms.version', '2026-03-managed-storage-v1')
            ->assertJsonMissingPath('data.summary.enabled_features.0');
    }

    public function test_free_plan_cannot_accept_managed_storage_terms(): void
    {
        [$user, $workspace] = $this->createWorkspaceUser(WorkspaceRole::Admin);

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/workspaces/current/managed-storage/terms/accept', [
            'accepted' => true,
            'terms_version' => '2026-03-managed-storage-v1',
        ])
            ->assertStatus(422)
            ->assertJsonPath('meta.code', 'workspace_feature_unavailable')
            ->assertJsonPath('meta.feature_key', 'managed_storage_enabled');

        $this->assertDatabaseMissing('workspace_feature_consents', [
            'workspace_id' => $workspace->getKey(),
            'feature_key' => 'managed_storage_enabled',
        ]);
    }

    public function test_admin_can_accept_managed_storage_terms_on_pro_plan_and_provision_target(): void
    {
        [$user, $workspace] = $this->createWorkspaceUser(WorkspaceRole::Admin);
        $this->assignPlan($workspace, 'pro');

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/workspaces/current/managed-storage/terms/accept', [
            'accepted' => true,
            'terms_version' => '2026-03-managed-storage-v1',
        ])
            ->assertOk()
            ->assertJsonPath('data.storage_target.is_platform_managed', true)
            ->assertJsonPath('data.storage_target.source', StorageTargetSource::PlatformManaged->value)
            ->assertJsonPath('data.summary.managed_storage.available', true)
            ->assertJsonPath('data.summary.managed_storage.ready', true)
            ->assertJsonPath('data.summary.enabled_features.0', 'managed_storage_enabled');

        $this->assertDatabaseHas('workspace_feature_consents', [
            'workspace_id' => $workspace->getKey(),
            'feature_key' => 'managed_storage_enabled',
            'feature_version' => '2026-03-managed-storage-v1',
            'accepted_by_id' => $user->getKey(),
        ]);

        $this->assertDatabaseHas('storage_targets', [
            'workspace_id' => $workspace->getKey(),
            'source' => StorageTargetSource::PlatformManaged->value,
            'bucket' => 'platform-managed-backups',
            'prefix' => 'managed/workspaces/'.$workspace->getKey(),
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'actor_id' => $user->getKey(),
            'event' => 'managed_storage.terms_accepted',
        ]);
    }

    public function test_managed_storage_artifact_registration_enforces_workspace_quota(): void
    {
        [, $workspace] = $this->createWorkspaceUser(WorkspaceRole::Admin);
        $this->assignPlan($workspace, 'pro', [
            'managed_storage_quota_gb' => 1,
        ]);

        WorkspaceFeatureConsent::query()->create([
            'workspace_id' => $workspace->getKey(),
            'feature_key' => 'managed_storage_enabled',
            'feature_version' => '2026-03-managed-storage-v1',
            'accepted_at' => now(),
        ]);

        $storageTarget = StorageTarget::query()->create([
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

        $agent = $this->createAgent($workspace);
        [$credentialId, $credentialSecret] = $this->createAgentCredential($agent);

        $job = BackupJob::query()->create([
            'public_id' => (string) Str::ulid(),
            'workspace_id' => $workspace->getKey(),
            'agent_id' => $agent->getKey(),
            'job_type' => BackupJobType::BackupDatabase,
            'status' => BackupJobStatus::Running,
            'progress_percentage' => 10,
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
        ]);

        $storagePath = 'managed/workspaces/'.$workspace->getKey().'/backup_app-20260325.sql.gz';

        $this->mock(PlatformManagedStorageService::class, function (MockInterface $mock) use ($storagePath): void {
            $mock->shouldReceive('isConfigured')->andReturn(true);
            $mock->shouldReceive('termsVersion')->andReturn('2026-03-managed-storage-v1');
            $mock->shouldReceive('termsDocumentUri')->andReturn('https://example.test/legal/managed-storage-v1');
            $mock->shouldReceive('deleteObject')
                ->once()
                ->with($storagePath);
        });

        $this->withHeaders($this->agentHeaders($agent, $credentialId, $credentialSecret))
            ->postJson("/api/v1/agents/jobs/{$job->public_id}/artifacts", [
                'name' => 'backup_app-20260325.sql.gz',
                'storage_provider' => 's3',
                'storage_bucket' => 'platform-managed-backups',
                'storage_region' => 'eu-central-1',
                'storage_endpoint' => 'https://managed-storage.example.test',
                'storage_path' => $storagePath,
                'size_bytes' => 2 * 1024 * 1024 * 1024,
                'checksum_sha256' => str_repeat('b', 64),
                'compression_algorithm' => 'gzip',
            ])
            ->assertStatus(422)
            ->assertJsonPath('meta.code', 'workspace_limit_exceeded')
            ->assertJsonPath('meta.metric', 'managed_storage_quota_gb')
            ->assertJsonPath('meta.storage_source', 'platform_managed');

        $this->assertDatabaseCount('backup_artifacts', 0);
    }

    /**
     * @param  array<string, int|string|null>  $limitOverrides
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
    private function createWorkspaceUser(WorkspaceRole $role): array
    {
        $user = User::factory()->create();
        $workspace = Workspace::query()->create([
            'name' => 'Managed Storage Workspace',
            'slug' => 'managed-storage-'.Str::lower(Str::random(6)),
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

    private function createAgent(Workspace $workspace): Agent
    {
        return Agent::query()->create([
            'public_id' => (string) Str::ulid(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'managed-runner-01',
            'status' => AgentStatus::Pending,
            'fingerprint' => 'sha256:managed-storage-agent',
            'hostname' => 'managed-runner.internal',
            'platform' => 'linux/amd64',
            'version' => '0.1.0',
            'labels' => [],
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
