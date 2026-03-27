<?php

namespace Tests\Feature\Api\Agents;

use App\Application\Agents\Support\AgentSecretHasher;
use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Models\Agent;
use App\Models\AgentIdentity;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AgentCredentialManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_operator_can_list_rotate_and_revoke_agent_credentials_without_secret_leakage(): void
    {
        [$operator, $workspace] = $this->createWorkspaceUser(WorkspaceRole::Operator);
        $agent = $this->createAgentWithCredential($workspace, 'agent-secret-primary');

        Sanctum::actingAs($operator);

        $this->getJson("/api/v1/workspaces/current/agents/{$agent['agent']->public_id}/credentials")
            ->assertOk()
            ->assertJsonPath('data.credentials.0.id', $agent['identity']->public_id)
            ->assertJsonPath('data.credentials.0.status', 'active')
            ->assertJsonMissingPath('data.credentials.0.secret')
            ->assertJsonPath('data.policy.max_active_credentials', 2)
            ->assertJsonPath('data.policy.active_credential_count', 1);

        $rotateResponse = $this->postJson(
            "/api/v1/workspaces/current/agents/{$agent['agent']->public_id}/credentials/rotate",
        );

        $newCredentialId = (string) $rotateResponse->json('data.credential.id');
        $newCredentialSecret = (string) $rotateResponse->json('data.plain_text_secret');

        $rotateResponse
            ->assertCreated()
            ->assertJsonPath('data.credential.id', $newCredentialId)
            ->assertJsonPath('data.credential.issued_via', 'operator_rotation')
            ->assertJsonPath('data.policy.active_credential_count', 2)
            ->assertJsonPath('data.policy.can_issue_replacement', false);

        $this->assertNotEmpty($newCredentialSecret);
        $this->assertDatabaseHas('agent_identities', [
            'public_id' => $newCredentialId,
            'agent_id' => $agent['agent']->getKey(),
        ]);

        $this->postJson(
            "/api/v1/workspaces/current/agents/{$agent['agent']->public_id}/credentials/rotate",
        )
            ->assertStatus(422)
            ->assertJsonPath('meta.code', 'agent_active_credential_limit_reached');

        $this->postJson(
            "/api/v1/workspaces/current/agents/{$agent['agent']->public_id}/credentials/{$agent['identity']->public_id}/revoke",
            [
                'reason' => 'compromised',
            ],
        )
            ->assertOk()
            ->assertJsonPath('data.credential.id', $agent['identity']->public_id)
            ->assertJsonPath('data.credential.status', 'revoked')
            ->assertJsonPath('data.credential.revocation_reason', 'compromised')
            ->assertJsonPath('data.policy.active_credential_count', 1)
            ->assertJsonPath('data.policy.can_issue_replacement', true);

        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'actor_id' => $operator->getKey(),
            'event' => 'agent.credential.rotated',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'actor_id' => $operator->getKey(),
            'event' => 'agent.credential.revoked',
        ]);
    }

    public function test_viewer_cannot_access_agent_credential_management_endpoints(): void
    {
        [$viewer, $workspace] = $this->createWorkspaceUser(WorkspaceRole::Viewer);
        $agent = $this->createAgentWithCredential($workspace, 'agent-secret-viewer');

        Sanctum::actingAs($viewer);

        $this->getJson("/api/v1/workspaces/current/agents/{$agent['agent']->public_id}/credentials")
            ->assertForbidden();

        $this->postJson("/api/v1/workspaces/current/agents/{$agent['agent']->public_id}/credentials/rotate")
            ->assertForbidden();
    }

    public function test_operator_rotation_supports_zero_downtime_cutover_until_the_new_credential_checks_in(): void
    {
        [$operator, $workspace] = $this->createWorkspaceUser(WorkspaceRole::Operator);
        $agent = $this->createAgentWithCredential($workspace, 'agent-secret-cutover');

        Sanctum::actingAs($operator);

        $rotationResponse = $this->postJson(
            "/api/v1/workspaces/current/agents/{$agent['agent']->public_id}/credentials/rotate",
        )->assertCreated();

        $newCredentialId = (string) $rotationResponse->json('data.credential.id');
        $newCredentialSecret = (string) $rotationResponse->json('data.plain_text_secret');

        $this->withHeaders($this->agentHeaders(
            $agent['agent'],
            $agent['identity']->public_id,
            $agent['secret'],
        ))->postJson('/api/v1/agents/check-in', [
            'hostname' => 'credential-cutover.internal',
            'platform' => 'linux/amd64',
            'version' => '0.3.1',
        ])
            ->assertOk()
            ->assertJsonPath('data.credential.id', $agent['identity']->public_id);

        $this->withHeaders($this->agentHeaders(
            $agent['agent'],
            $newCredentialId,
            $newCredentialSecret,
        ))->postJson('/api/v1/agents/check-in', [
            'hostname' => 'credential-cutover.internal',
            'platform' => 'linux/amd64',
            'version' => '0.3.2',
        ])
            ->assertOk()
            ->assertJsonPath('data.credential.id', $newCredentialId);

        $this->assertDatabaseHas('agent_identities', [
            'id' => $agent['identity']->getKey(),
            'revocation_reason' => 'rotated',
        ]);

        $this->withHeaders($this->agentHeaders(
            $agent['agent'],
            $agent['identity']->public_id,
            $agent['secret'],
        ))->postJson('/api/v1/agents/check-in', [
            'hostname' => 'credential-cutover.internal',
        ])
            ->assertStatus(401)
            ->assertJsonPath('meta.code', 'agent_credential_superseded');
    }

    public function test_revoked_agent_credentials_fail_authentication_immediately(): void
    {
        [$operator, $workspace] = $this->createWorkspaceUser(WorkspaceRole::Admin);
        $agent = $this->createAgentWithCredential($workspace, 'agent-secret-revoke');

        Sanctum::actingAs($operator);

        $this->postJson(
            "/api/v1/workspaces/current/agents/{$agent['agent']->public_id}/credentials/{$agent['identity']->public_id}/revoke",
            [
                'reason' => 'incident_response',
            ],
        )->assertOk();

        $this->withHeaders($this->agentHeaders(
            $agent['agent'],
            $agent['identity']->public_id,
            $agent['secret'],
        ))->postJson('/api/v1/agents/check-in', [
            'hostname' => 'credential-revoked.internal',
        ])
            ->assertStatus(401)
            ->assertJsonPath('meta.code', 'agent_credential_revoked')
            ->assertJsonPath('meta.reason', 'incident_response');
    }

    /**
     * @return array{0: User, 1: Workspace}
     */
    private function createWorkspaceUser(WorkspaceRole $role): array
    {
        $user = User::factory()->create();
        $workspace = Workspace::query()->create([
            'name' => 'Credential Management Workspace',
            'slug' => 'credential-management-'.Str::lower(Str::random(6)),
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

    /**
     * @return array{agent: Agent, identity: AgentIdentity, secret: string}
     */
    private function createAgentWithCredential(Workspace $workspace, string $secret): array
    {
        $agent = Agent::query()->create([
            'public_id' => (string) Str::ulid(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'managed-agent',
            'status' => AgentStatus::Active,
            'fingerprint' => 'sha256:managed-agent-'.Str::lower(Str::random(8)),
            'hostname' => 'managed-agent.internal',
            'platform' => 'linux/amd64',
            'version' => '0.3.0',
            'labels' => [],
            'metadata' => [],
            'registered_at' => now(),
            'last_seen_at' => now(),
        ]);

        $identity = AgentIdentity::query()->create([
            'public_id' => (string) Str::ulid(),
            'agent_id' => $agent->getKey(),
            'key_algorithm' => 'ed25519',
            'public_key' => base64_encode(random_bytes(32)),
            'fingerprint' => $agent->fingerprint,
            'credential_hash' => app(AgentSecretHasher::class)->make($secret),
            'issued_at' => now(),
            'metadata' => [
                'issued_via' => 'registration',
            ],
        ]);

        return compact('agent', 'identity', 'secret');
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
