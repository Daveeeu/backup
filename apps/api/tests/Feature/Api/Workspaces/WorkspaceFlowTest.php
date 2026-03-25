<?php

namespace Tests\Feature\Api\Workspaces;

use App\Domain\Subscriptions\Enums\WorkspaceSubscriptionStatus;
use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Models\WorkspaceSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WorkspaceFlowTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_workspace_creation_provisions_owner_membership_and_free_subscription(): void
    {
        $user = User::factory()->create();

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/workspaces', [
            'name' => 'Northstar Labs',
        ]);

        $workspaceId = $response->json('data.workspace.workspace.id');

        $response
            ->assertCreated()
            ->assertJsonPath('data.workspace.role', 'owner')
            ->assertJsonPath('data.workspace.workspace.subscription.plan.code', Plan::CODE_FREE);

        $this->assertDatabaseHas('workspaces', [
            'id' => $workspaceId,
            'name' => 'Northstar Labs',
        ]);

        $this->assertDatabaseHas('workspace_members', [
            'workspace_id' => $workspaceId,
            'user_id' => $user->getKey(),
            'role' => WorkspaceRole::Owner->value,
        ]);

        $this->assertDatabaseHas('workspace_subscriptions', [
            'workspace_id' => $workspaceId,
            'status' => WorkspaceSubscriptionStatus::Active->value,
        ]);

        $this->assertDatabaseHas('users', [
            'id' => $user->getKey(),
            'current_workspace_id' => $workspaceId,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspaceId,
            'actor_id' => $user->getKey(),
            'event' => 'workspace.created',
        ]);
    }

    public function test_workspace_switch_and_member_listing_are_scoped_to_memberships(): void
    {
        $user = User::factory()->create();
        $teammate = User::factory()->create();
        $outsiderWorkspace = Workspace::query()->create([
            'name' => 'Restricted',
            'slug' => 'restricted',
            'created_by' => $teammate->getKey(),
        ]);
        $accessibleWorkspace = Workspace::query()->create([
            'name' => 'Accessible',
            'slug' => 'accessible',
            'created_by' => $user->getKey(),
        ]);

        WorkspaceMember::query()->create([
            'workspace_id' => $accessibleWorkspace->getKey(),
            'user_id' => $user->getKey(),
            'role' => WorkspaceRole::Admin,
        ]);
        WorkspaceMember::query()->create([
            'workspace_id' => $accessibleWorkspace->getKey(),
            'user_id' => $teammate->getKey(),
            'role' => WorkspaceRole::Viewer,
        ]);
        WorkspaceMember::query()->create([
            'workspace_id' => $outsiderWorkspace->getKey(),
            'user_id' => $teammate->getKey(),
            'role' => WorkspaceRole::Owner,
        ]);

        WorkspaceSubscription::query()->create([
            'workspace_id' => $accessibleWorkspace->getKey(),
            'plan_id' => Plan::query()->where('code', Plan::CODE_FREE)->value('id'),
            'status' => WorkspaceSubscriptionStatus::Active,
            'seats' => 2,
            'current_period_start' => now(),
            'current_period_end' => now()->addMonth(),
            'cancel_at_period_end' => false,
        ]);
        WorkspaceSubscription::query()->create([
            'workspace_id' => $outsiderWorkspace->getKey(),
            'plan_id' => Plan::query()->where('code', Plan::CODE_FREE)->value('id'),
            'status' => WorkspaceSubscriptionStatus::Active,
            'seats' => 1,
            'current_period_start' => now(),
            'current_period_end' => now()->addMonth(),
            'cancel_at_period_end' => false,
        ]);

        $user->forceFill([
            'current_workspace_id' => $accessibleWorkspace->getKey(),
        ])->save();

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/workspaces/current')
            ->assertOk()
            ->assertJsonPath('data.current_workspace.workspace.id', $accessibleWorkspace->getKey())
            ->assertJsonPath('data.current_workspace.role', WorkspaceRole::Admin->value);

        $this->getJson('/api/v1/workspaces/current/members')
            ->assertOk()
            ->assertJsonCount(2, 'data.members');

        $this->putJson('/api/v1/workspaces/current', [
            'workspace_id' => $outsiderWorkspace->getKey(),
        ])->assertForbidden();

        WorkspaceMember::query()->create([
            'workspace_id' => $outsiderWorkspace->getKey(),
            'user_id' => $user->getKey(),
            'role' => WorkspaceRole::Viewer,
        ]);

        $this->putJson('/api/v1/workspaces/current', [
            'workspace_id' => $outsiderWorkspace->getKey(),
        ])
            ->assertOk()
            ->assertJsonPath('data.current_workspace.workspace.id', $outsiderWorkspace->getKey())
            ->assertJsonPath('data.current_workspace.role', WorkspaceRole::Viewer->value);

        $this->assertDatabaseHas('users', [
            'id' => $user->getKey(),
            'current_workspace_id' => $outsiderWorkspace->getKey(),
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $outsiderWorkspace->getKey(),
            'actor_id' => $user->getKey(),
            'event' => 'workspace.switched',
        ]);
    }
}
