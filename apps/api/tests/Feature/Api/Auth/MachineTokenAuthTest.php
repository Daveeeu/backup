<?php

namespace Tests\Feature\Api\Auth;

use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MachineTokenAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_operator_can_issue_and_list_workspace_api_tokens_from_a_browser_session(): void
    {
        [$user, $workspace] = $this->createWorkspaceMember(WorkspaceRole::Operator);

        $createResponse = $this->browserClient($user)->postJson('/api/v1/workspaces/current/api-tokens', [
            'name' => 'CLI automation',
            'abilities' => ['workspace.read', 'workspace.write'],
            'expires_in_days' => 14,
        ]);

        $plainTextToken = $createResponse->json('data.plain_text_token');
        $tokenPublicId = $createResponse->json('data.token.id');

        $createResponse
            ->assertCreated()
            ->assertJsonPath('data.token.name', 'CLI automation')
            ->assertJsonPath('data.token.abilities.0', 'workspace.read')
            ->assertJsonPath('data.token.abilities.1', 'workspace.write')
            ->assertJsonPath('data.available_scopes.0.value', 'workspace.read');

        $this->assertIsString($plainTextToken);
        $this->assertStringContainsString('|', $plainTextToken);
        $this->assertDatabaseHas('personal_access_tokens', [
            'public_id' => $tokenPublicId,
            'tokenable_id' => $user->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'CLI automation',
        ]);

        $storedTokenHash = (string) DB::table('personal_access_tokens')
            ->where('public_id', $tokenPublicId)
            ->value('token');

        $this->assertStringNotContainsString($plainTextToken, $storedTokenHash);

        $this->browserClient($user)
            ->getJson('/api/v1/workspaces/current/api-tokens')
            ->assertOk()
            ->assertJsonCount(1, 'data.tokens')
            ->assertJsonMissingPath('data.tokens.0.plain_text_token')
            ->assertJsonPath('data.tokens.0.id', $tokenPublicId);

        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'actor_id' => $user->getKey(),
            'event' => 'auth.api_token_created',
        ]);
    }

    public function test_machine_token_is_workspace_bound_and_read_only_scope_blocks_write_routes(): void
    {
        [$user, $primaryWorkspace] = $this->createWorkspaceMember(WorkspaceRole::Operator);
        [, $secondaryWorkspace] = $this->createWorkspaceMember(WorkspaceRole::Operator, null, $user);

        $tokenResponse = $this->browserClient($user)->postJson('/api/v1/workspaces/current/api-tokens', [
            'name' => 'Read-only integration',
            'abilities' => ['workspace.read'],
        ])->assertCreated();

        $plainTextToken = (string) $tokenResponse->json('data.plain_text_token');
        $tokenPublicId = (string) $tokenResponse->json('data.token.id');

        $user->forceFill([
            'current_workspace_id' => $secondaryWorkspace->getKey(),
        ])->save();

        $this->machineClient($plainTextToken)
            ->getJson('/api/v1/workspaces/current')
            ->assertOk()
            ->assertJsonPath('data.current_workspace.workspace.id', $primaryWorkspace->getKey());

        $this->machineClient($plainTextToken)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.account.current_workspace.workspace.id', $primaryWorkspace->getKey());

        $this->machineClient($plainTextToken)
            ->postJson('/api/v1/workspaces/current/backup-policies', [])
            ->assertForbidden()
            ->assertJsonPath('message', 'The machine token does not include the required API scope.');

        $this->assertNotNull(
            PersonalAccessToken::query()->where('public_id', $tokenPublicId)->value('last_used_at')
        );
    }

    public function test_machine_tokens_cannot_call_session_only_endpoints_and_revocation_invalidates_them(): void
    {
        [$user] = $this->createWorkspaceMember(WorkspaceRole::Operator);

        $tokenResponse = $this->browserClient($user)->postJson('/api/v1/workspaces/current/api-tokens', [
            'name' => 'Automation runner',
            'abilities' => ['workspace.read', 'workspace.write'],
        ])->assertCreated();

        $plainTextToken = (string) $tokenResponse->json('data.plain_text_token');
        $tokenPublicId = (string) $tokenResponse->json('data.token.id');

        $this->machineClient($plainTextToken)
            ->getJson('/api/v1/workspaces/current/api-tokens')
            ->assertForbidden()
            ->assertJsonPath('message', 'Browser session authentication is required for this endpoint.');

        $this->machineClient($plainTextToken)
            ->postJson('/api/v1/auth/logout')
            ->assertForbidden()
            ->assertJsonPath('message', 'Browser session authentication is required for this endpoint.');

        $this->browserClient($user)
            ->deleteJson("/api/v1/workspaces/current/api-tokens/{$tokenPublicId}")
            ->assertOk()
            ->assertJsonPath('message', 'Workspace API token revoked.');

        $this->machineClient($plainTextToken)
            ->getJson('/api/v1/workspaces/current')
            ->assertUnauthorized();

        $this->assertDatabaseMissing('personal_access_tokens', [
            'public_id' => $tokenPublicId,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $user->getKey(),
            'event' => 'auth.api_token_revoked',
        ]);
    }

    public function test_viewer_cannot_issue_workspace_write_tokens(): void
    {
        [$user] = $this->createWorkspaceMember(WorkspaceRole::Viewer);

        $this->browserClient($user)
            ->postJson('/api/v1/workspaces/current/api-tokens', [
                'name' => 'Viewer escalation attempt',
                'abilities' => ['workspace.read', 'workspace.write'],
            ])
            ->assertForbidden()
            ->assertJsonPath(
                'message',
                'The current workspace role cannot issue an API token with the requested scope set.',
            );
    }

    /**
     * @return array{0: User, 1: Workspace}
     */
    private function createWorkspaceMember(
        WorkspaceRole $role,
        ?Workspace $workspace = null,
        ?User $user = null,
    ): array {
        $user ??= User::factory()->create();

        if ($workspace === null) {
            $workspace = Workspace::query()->create([
                'name' => 'API Token Workspace '.Str::upper(Str::random(4)),
                'slug' => 'api-token-workspace-'.Str::lower(Str::random(6)),
                'created_by' => $user->getKey(),
            ]);
        }

        WorkspaceMember::query()->create([
            'workspace_id' => $workspace->getKey(),
            'user_id' => $user->getKey(),
            'role' => $role,
        ]);

        if ($user->current_workspace_id === null) {
            $user->forceFill([
                'current_workspace_id' => $workspace->getKey(),
            ])->save();
        }

        return [$user->fresh(), $workspace];
    }

    private function browserClient(User $user): static
    {
        app('auth')->forgetGuards();
        $this->flushHeaders();
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->withHeader('Accept', 'application/json');

        return $this->actingAs($user, 'web');
    }

    private function machineClient(string $plainTextToken): static
    {
        app('auth')->forgetGuards();
        auth()->guard('web')->logout();
        $this->flushHeaders();
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->withHeader('Accept', 'application/json');

        return $this->withToken($plainTextToken);
    }
}
