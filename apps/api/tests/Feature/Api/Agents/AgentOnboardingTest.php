<?php

namespace Tests\Feature\Api\Agents;

use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Models\Agent;
use App\Models\AgentRegistration;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AgentOnboardingTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_workspace_admin_can_generate_agent_registration_token(): void
    {
        [$user, $workspace] = $this->createWorkspaceOperator(WorkspaceRole::Admin);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/workspaces/current/agent-registrations', [
            'name' => 'Primary staging runner',
            'expires_in_minutes' => 45,
        ]);

        $registrationPublicId = $response->json('data.registration.id');

        $response
            ->assertCreated()
            ->assertJsonPath('data.registration.name', 'Primary staging runner')
            ->assertJsonPath('data.registration.id', $registrationPublicId);

        $this->assertMatchesRegularExpression(
            '/^agtreg_[A-Z0-9]{26}\.[A-Za-z0-9]+$/',
            $response->json('data.plain_text_token'),
        );

        $this->assertDatabaseHas('agent_registrations', [
            'public_id' => $registrationPublicId,
            'workspace_id' => $workspace->getKey(),
            'created_by' => $user->getKey(),
            'name' => 'Primary staging runner',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'actor_id' => $user->getKey(),
            'event' => 'agent.registration_token.created',
        ]);
    }

    public function test_agent_can_register_once_with_a_workspace_token(): void
    {
        [$user, $workspace] = $this->createWorkspaceOperator(WorkspaceRole::Owner);

        Sanctum::actingAs($user);

        $tokenResponse = $this->postJson('/api/v1/workspaces/current/agent-registrations', [
            'name' => 'Edge database host',
        ])->assertCreated();

        $plainTextToken = $tokenResponse->json('data.plain_text_token');

        $registrationResponse = $this->postJson('/api/v1/agents/register', [
            'registration_token' => $plainTextToken,
            'name' => 'db-edge-01',
            'hostname' => 'db-edge-01.internal',
            'platform' => 'linux/amd64',
            'version' => '0.1.0',
            'fingerprint' => 'sha256:agent-fingerprint-001',
            'key_algorithm' => 'ed25519',
            'public_key' => base64_encode(random_bytes(32)),
            'labels' => [
                'environment' => 'staging',
                'role' => 'postgres-backup',
            ],
        ]);

        $agentPublicId = $registrationResponse->json('data.agent.id');
        $credentialId = $registrationResponse->json('data.credential.id');
        $credentialSecret = $registrationResponse->json('data.credential.secret');

        $registrationResponse
            ->assertCreated()
            ->assertJsonPath('data.agent.status', AgentStatus::Pending->value)
            ->assertJsonPath('data.agent.workspace.id', $workspace->getKey())
            ->assertJsonPath('data.credential.id', $credentialId);

        $this->assertNotEmpty($credentialSecret);

        $agent = Agent::query()->where('public_id', $agentPublicId)->firstOrFail();

        $this->assertDatabaseHas('agents', [
            'id' => $agent->getKey(),
            'workspace_id' => $workspace->getKey(),
            'status' => AgentStatus::Pending->value,
            'fingerprint' => 'sha256:agent-fingerprint-001',
        ]);

        $this->assertDatabaseHas('agent_identities', [
            'agent_id' => $agent->getKey(),
            'public_id' => $credentialId,
            'fingerprint' => 'sha256:agent-fingerprint-001',
        ]);

        $this->assertDatabaseHas('agent_registrations', [
            'used_by_agent_id' => $agent->getKey(),
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'event' => 'agent.registered',
        ]);

        $this->postJson('/api/v1/agents/register', [
            'registration_token' => $plainTextToken,
            'name' => 'db-edge-02',
            'fingerprint' => 'sha256:agent-fingerprint-002',
            'key_algorithm' => 'ed25519',
            'public_key' => base64_encode(random_bytes(32)),
        ])->assertStatus(422);
    }

    public function test_free_plan_blocks_agent_registration_token_generation_and_registration_beyond_limit(): void
    {
        [$user, $workspace] = $this->createWorkspaceOperator(WorkspaceRole::Owner);

        Agent::query()->create([
            'public_id' => (string) Str::ulid(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'agent-01',
            'status' => AgentStatus::Pending,
            'fingerprint' => 'sha256:limit-agent-01',
            'hostname' => 'agent-01.internal',
            'platform' => 'linux/amd64',
            'version' => '0.1.0',
            'labels' => [],
            'metadata' => [],
            'registered_at' => now(),
        ]);
        Agent::query()->create([
            'public_id' => (string) Str::ulid(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'agent-02',
            'status' => AgentStatus::Pending,
            'fingerprint' => 'sha256:limit-agent-02',
            'hostname' => 'agent-02.internal',
            'platform' => 'linux/amd64',
            'version' => '0.1.0',
            'labels' => [],
            'metadata' => [],
            'registered_at' => now(),
        ]);

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/workspaces/current/agent-registrations', [
            'name' => 'Overflow agent',
        ])
            ->assertStatus(422)
            ->assertJsonPath('meta.code', 'workspace_limit_exceeded')
            ->assertJsonPath('meta.metric', 'agents');

        Agent::query()->delete();

        $plainTextToken = $this->postJson('/api/v1/workspaces/current/agent-registrations', [
            'name' => 'Deferred agent',
        ])->assertCreated()->json('data.plain_text_token');

        Agent::query()->create([
            'public_id' => (string) Str::ulid(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'agent-03',
            'status' => AgentStatus::Pending,
            'fingerprint' => 'sha256:limit-agent-03',
            'hostname' => 'agent-03.internal',
            'platform' => 'linux/amd64',
            'version' => '0.1.0',
            'labels' => [],
            'metadata' => [],
            'registered_at' => now(),
        ]);
        Agent::query()->create([
            'public_id' => (string) Str::ulid(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'agent-04',
            'status' => AgentStatus::Pending,
            'fingerprint' => 'sha256:limit-agent-04',
            'hostname' => 'agent-04.internal',
            'platform' => 'linux/amd64',
            'version' => '0.1.0',
            'labels' => [],
            'metadata' => [],
            'registered_at' => now(),
        ]);

        $this->postJson('/api/v1/agents/register', [
            'registration_token' => $plainTextToken,
            'name' => 'agent-overflow-register',
            'hostname' => 'agent-overflow-register.internal',
            'platform' => 'linux/amd64',
            'version' => '0.1.0',
            'fingerprint' => 'sha256:limit-agent-register',
            'key_algorithm' => 'ed25519',
            'public_key' => base64_encode(random_bytes(32)),
        ])
            ->assertStatus(422)
            ->assertJsonPath('meta.code', 'workspace_limit_exceeded')
            ->assertJsonPath('meta.metric', 'agents');
    }

    public function test_expired_registration_token_is_rejected(): void
    {
        [$user, $workspace] = $this->createWorkspaceOperator(WorkspaceRole::Owner);

        $publicId = (string) Str::ulid();
        $secret = Str::random(64);

        AgentRegistration::query()->create([
            'public_id' => $publicId,
            'workspace_id' => $workspace->getKey(),
            'created_by' => $user->getKey(),
            'name' => 'Expired token',
            'token_hash' => hash('sha256', $secret),
            'expires_at' => now()->subMinute(),
        ]);

        $response = $this->postJson('/api/v1/agents/register', [
            'registration_token' => sprintf('agtreg_%s.%s', $publicId, $secret),
            'name' => 'db-edge-expired',
            'fingerprint' => 'sha256:agent-fingerprint-expired',
            'key_algorithm' => 'ed25519',
            'public_key' => base64_encode(random_bytes(32)),
        ]);

        $response
            ->assertStatus(422)
            ->assertJsonPath('errors.registration_token.0', 'The registration token is invalid or expired.');
    }

    public function test_agent_check_in_updates_last_seen_and_status_endpoint_resolves_offline(): void
    {
        [$user, $workspace] = $this->createWorkspaceOperator(WorkspaceRole::Admin);

        Sanctum::actingAs($user);

        $tokenResponse = $this->postJson('/api/v1/workspaces/current/agent-registrations', [
            'name' => 'Heartbeat node',
        ])->assertCreated();

        $registrationResponse = $this->postJson('/api/v1/agents/register', [
            'registration_token' => $tokenResponse->json('data.plain_text_token'),
            'name' => 'db-heartbeat-01',
            'hostname' => 'db-heartbeat-01.internal',
            'platform' => 'linux/arm64',
            'version' => '0.1.0',
            'fingerprint' => 'sha256:agent-fingerprint-heartbeat',
            'key_algorithm' => 'ed25519',
            'public_key' => base64_encode(random_bytes(32)),
        ])->assertCreated();

        $agentPublicId = $registrationResponse->json('data.agent.id');
        $credentialId = $registrationResponse->json('data.credential.id');
        $credentialSecret = $registrationResponse->json('data.credential.secret');

        $this->withHeaders([
            'Authorization' => 'Bearer '.$credentialSecret,
            'X-Agent-Id' => $agentPublicId,
            'X-Agent-Credential-Id' => $credentialId,
        ])->postJson('/api/v1/agents/check-in', [
            'hostname' => 'db-heartbeat-01.internal',
            'platform' => 'linux/arm64',
            'version' => '0.1.1',
            'labels' => [
                'environment' => 'production',
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.agent.status', AgentStatus::Active->value);

        $agent = Agent::query()->where('public_id', $agentPublicId)->firstOrFail();

        $this->assertDatabaseHas('agents', [
            'id' => $agent->getKey(),
            'status' => AgentStatus::Active->value,
            'version' => '0.1.1',
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/workspaces/current/agents/'.$agentPublicId)
            ->assertOk()
            ->assertJsonPath('data.agent.status', AgentStatus::Active->value);

        $agent->forceFill([
            'status' => AgentStatus::Active,
            'last_seen_at' => now()->subSeconds(config('agents.offline_after_seconds', 90) + 10),
        ])->save();

        $this->getJson('/api/v1/workspaces/current/agents/'.$agentPublicId)
            ->assertOk()
            ->assertJsonPath('data.agent.status', AgentStatus::Offline->value);

        $this->assertDatabaseHas('agents', [
            'id' => $agent->getKey(),
            'status' => AgentStatus::Offline->value,
        ]);
    }

    /**
     * @return array{0: User, 1: Workspace}
     */
    private function createWorkspaceOperator(WorkspaceRole $role): array
    {
        $user = User::factory()->create();
        $workspace = Workspace::query()->create([
            'name' => 'Northstar Agents',
            'slug' => 'northstar-agents-'.Str::lower(Str::random(6)),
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
}
