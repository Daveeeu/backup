<?php

namespace Tests\Feature\Api\Agents;

use App\Application\Agents\Support\AgentSecretHasher;
use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Models\Agent;
use App\Models\AgentIdentity;
use App\Models\AgentRegistration;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AgentCredentialSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_new_registration_tokens_and_agent_credentials_use_strong_hashes(): void
    {
        [$user, $workspace] = $this->createWorkspaceOperator(WorkspaceRole::Owner);

        Sanctum::actingAs($user);

        $tokenResponse = $this->postJson('/api/v1/workspaces/current/agent-registrations', [
            'name' => 'Strong hashing node',
        ])->assertCreated();

        $registration = AgentRegistration::query()->latest('id')->firstOrFail();

        $this->assertFalse((bool) preg_match('/\A[a-f0-9]{64}\z/i', $registration->token_hash));
        $this->assertTrue(app(AgentSecretHasher::class)->matches(
            explode('.', $tokenResponse->json('data.plain_text_token'), 2)[1],
            $registration->token_hash,
        ));

        $registerResponse = $this->postJson('/api/v1/agents/register', [
            'registration_token' => $tokenResponse->json('data.plain_text_token'),
            'name' => 'strong-hash-agent',
            'fingerprint' => 'sha256:strong-hash-agent',
            'key_algorithm' => 'ed25519',
            'public_key' => base64_encode(random_bytes(32)),
        ])->assertCreated();

        $identity = AgentIdentity::query()
            ->where('public_id', $registerResponse->json('data.credential.id'))
            ->firstOrFail();

        $this->assertFalse((bool) preg_match('/\A[a-f0-9]{64}\z/i', $identity->credential_hash));
        $this->assertTrue(app(AgentSecretHasher::class)->matches(
            $registerResponse->json('data.credential.secret'),
            $identity->credential_hash,
        ));
    }

    public function test_legacy_credentials_can_rotate_without_downtime_and_old_secret_gets_revoked(): void
    {
        $agent = $this->createAgentWithLegacyCredential();
        $headers = $this->agentHeaders($agent['agent'], $agent['identity']->public_id, $agent['secret']);

        $this->withHeaders($headers)
            ->postJson('/api/v1/agents/check-in', [
                'hostname' => 'legacy-agent.internal',
                'platform' => 'linux/amd64',
                'version' => '0.2.0',
            ])
            ->assertOk()
            ->assertJsonPath('data.credential.rotation_recommended', true)
            ->assertJsonPath('data.credential.rotation_reason', 'legacy_hash');

        $rotationResponse = $this->withHeaders($headers)
            ->postJson('/api/v1/agents/credentials/rotate')
            ->assertOk();

        $newCredentialId = $rotationResponse->json('data.credential.id');
        $newCredentialSecret = $rotationResponse->json('data.credential.secret');

        $this->assertNotSame($agent['identity']->public_id, $newCredentialId);
        $this->assertNotSame($agent['secret'], $newCredentialSecret);

        $this->withHeaders($this->agentHeaders($agent['agent'], $newCredentialId, $newCredentialSecret))
            ->postJson('/api/v1/agents/check-in', [
                'hostname' => 'legacy-agent.internal',
                'platform' => 'linux/amd64',
                'version' => '0.2.1',
            ])
            ->assertOk()
            ->assertJsonPath('data.credential.rotation_recommended', false);

        $this->assertDatabaseHas('agent_identities', [
            'id' => $agent['identity']->getKey(),
            'revocation_reason' => 'rotated',
        ]);

        $this->withHeaders($headers)
            ->postJson('/api/v1/agents/check-in', [
                'hostname' => 'legacy-agent.internal',
            ])
            ->assertStatus(401)
            ->assertJsonPath('meta.code', 'agent_credential_superseded');
    }

    public function test_legacy_registration_token_hashes_remain_valid_for_agent_registration(): void
    {
        [$user, $workspace] = $this->createWorkspaceOperator(WorkspaceRole::Owner);

        $publicId = (string) Str::ulid();
        $secret = Str::random(64);

        AgentRegistration::query()->create([
            'public_id' => $publicId,
            'workspace_id' => $workspace->getKey(),
            'created_by' => $user->getKey(),
            'name' => 'Legacy token registration',
            'token_hash' => hash('sha256', $secret),
            'expires_at' => now()->addMinutes(30),
        ]);

        $this->postJson('/api/v1/agents/register', [
            'registration_token' => sprintf('agtreg_%s.%s', $publicId, $secret),
            'name' => 'legacy-register-agent',
            'fingerprint' => 'sha256:legacy-register-agent',
            'key_algorithm' => 'ed25519',
            'public_key' => base64_encode(random_bytes(32)),
        ])->assertCreated();
    }

    public function test_invalid_agent_credentials_are_rate_limited(): void
    {
        config([
            'agents.auth_failure_max_attempts' => 2,
            'agents.auth_failure_decay_seconds' => 300,
        ]);

        $agent = $this->createAgentWithHashedCredential();
        $headers = $this->agentHeaders($agent['agent'], $agent['identity']->public_id, 'wrong-secret');

        $this->withHeaders($headers)->postJson('/api/v1/agents/check-in', [])->assertStatus(401);
        $this->withHeaders($headers)->postJson('/api/v1/agents/check-in', [])->assertStatus(401);
        $this->withHeaders($headers)
            ->postJson('/api/v1/agents/check-in', [])
            ->assertStatus(429)
            ->assertJsonPath('meta.code', 'agent_credential_rate_limited');
    }

    /**
     * @return array{agent: Agent, identity: AgentIdentity, secret: string}
     */
    private function createAgentWithLegacyCredential(): array
    {
        return $this->createAgentWithCredential(hashWithLegacySha256: true);
    }

    /**
     * @return array{agent: Agent, identity: AgentIdentity, secret: string}
     */
    private function createAgentWithHashedCredential(): array
    {
        return $this->createAgentWithCredential(hashWithLegacySha256: false);
    }

    /**
     * @return array{agent: Agent, identity: AgentIdentity, secret: string}
     */
    private function createAgentWithCredential(bool $hashWithLegacySha256): array
    {
        [$user, $workspace] = $this->createWorkspaceOperator(WorkspaceRole::Admin);
        $agent = Agent::query()->create([
            'public_id' => (string) Str::ulid(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'credential-agent',
            'status' => AgentStatus::Pending,
            'fingerprint' => 'sha256:credential-agent-'.Str::lower(Str::random(8)),
            'hostname' => 'credential-agent.internal',
            'platform' => 'linux/amd64',
            'version' => '0.2.0',
            'labels' => [],
            'metadata' => [],
            'registered_at' => now(),
        ]);

        $secret = 'agent-secret-'.Str::lower(Str::random(24));

        $identity = AgentIdentity::query()->create([
            'public_id' => (string) Str::ulid(),
            'agent_id' => $agent->getKey(),
            'key_algorithm' => 'ed25519',
            'public_key' => base64_encode(random_bytes(32)),
            'fingerprint' => $agent->fingerprint,
            'credential_hash' => $hashWithLegacySha256
                ? hash('sha256', $secret)
                : app(AgentSecretHasher::class)->make($secret),
            'issued_at' => now(),
            'metadata' => [
                'seeded_by_test' => true,
                'workspace_id' => $workspace->getKey(),
                'user_id' => $user->getKey(),
            ],
        ]);

        return compact('agent', 'identity', 'secret');
    }

    /**
     * @return array{0: User, 1: Workspace}
     */
    private function createWorkspaceOperator(WorkspaceRole $role): array
    {
        $user = User::factory()->create();
        $workspace = Workspace::query()->create([
            'name' => 'Credential Security Workspace',
            'slug' => 'credential-security-'.Str::lower(Str::random(6)),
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

    private function agentHeaders(Agent $agent, string $credentialId, string $credentialSecret): array
    {
        return [
            'Authorization' => 'Bearer '.$credentialSecret,
            'X-Agent-Id' => $agent->public_id,
            'X-Agent-Credential-Id' => $credentialId,
        ];
    }
}
