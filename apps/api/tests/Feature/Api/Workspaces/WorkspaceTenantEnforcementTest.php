<?php

namespace Tests\Feature\Api\Workspaces;

use App\Application\Workspaces\Support\CurrentWorkspaceContext;
use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Models\DatabaseConnection;
use App\Models\Plan;
use App\Models\StorageTarget;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Models\WorkspaceSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WorkspaceTenantEnforcementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_workspace_scoped_models_automatically_filter_to_the_current_workspace_context(): void
    {
        [$primaryWorkspace, $secondaryWorkspace] = $this->createWorkspacePair();

        $primaryConnection = $this->createDatabaseConnection($primaryWorkspace, 'Primary DB');
        $secondaryConnection = $this->createDatabaseConnection($secondaryWorkspace, 'Secondary DB');
        $primaryStorage = $this->createStorageTarget($primaryWorkspace, 'Primary storage');
        $secondaryStorage = $this->createStorageTarget($secondaryWorkspace, 'Secondary storage');

        app(CurrentWorkspaceContext::class)->activate($primaryWorkspace);

        $this->assertSame([$primaryConnection->getKey()], DatabaseConnection::query()->pluck('id')->all());
        $this->assertSame([$primaryStorage->getKey()], StorageTarget::query()->pluck('id')->all());
        $this->assertNull(DatabaseConnection::query()->find($secondaryConnection->getKey()));
        $this->assertNull(StorageTarget::query()->find($secondaryStorage->getKey()));
    }

    public function test_workspace_scope_can_be_bypassed_for_internal_queries(): void
    {
        [$primaryWorkspace, $secondaryWorkspace] = $this->createWorkspacePair();

        $primaryConnection = $this->createDatabaseConnection($primaryWorkspace, 'Primary DB');
        $secondaryConnection = $this->createDatabaseConnection($secondaryWorkspace, 'Secondary DB');

        app(CurrentWorkspaceContext::class)->activate($primaryWorkspace);

        $visibleIds = DatabaseConnection::query()->orderBy('id')->pluck('id')->all();
        $allIds = DatabaseConnection::runWithoutWorkspaceScopeFor(
            'internal database inventory audit',
            fn (): array => DatabaseConnection::query()->orderBy('id')->pluck('id')->all()
        );

        $this->assertSame([$primaryConnection->getKey()], $visibleIds);
        $this->assertSame(
            [$primaryConnection->getKey(), $secondaryConnection->getKey()],
            $allIds,
        );
    }

    public function test_workspace_member_and_subscription_models_are_scoped_but_support_explicit_bypass(): void
    {
        [$primaryWorkspace, $secondaryWorkspace] = $this->createWorkspacePair();
        $user = User::factory()->create();

        $primaryMembership = WorkspaceMember::query()->create([
            'workspace_id' => $primaryWorkspace->getKey(),
            'user_id' => $user->getKey(),
            'role' => WorkspaceRole::Admin,
        ]);
        $secondaryMembership = WorkspaceMember::query()->create([
            'workspace_id' => $secondaryWorkspace->getKey(),
            'user_id' => $user->getKey(),
            'role' => WorkspaceRole::Viewer,
        ]);

        $planId = Plan::query()->where('code', Plan::CODE_FREE)->value('id');

        $primarySubscription = WorkspaceSubscription::query()->create([
            'workspace_id' => $primaryWorkspace->getKey(),
            'plan_id' => $planId,
            'status' => 'active',
            'seats' => 1,
            'current_period_start' => now(),
            'current_period_end' => now()->addMonth(),
            'cancel_at_period_end' => false,
        ]);
        $secondarySubscription = WorkspaceSubscription::query()->create([
            'workspace_id' => $secondaryWorkspace->getKey(),
            'plan_id' => $planId,
            'status' => 'active',
            'seats' => 2,
            'current_period_start' => now(),
            'current_period_end' => now()->addMonth(),
            'cancel_at_period_end' => false,
        ]);

        app(CurrentWorkspaceContext::class)->activate($primaryWorkspace);

        $this->assertSame([$primaryMembership->getKey()], WorkspaceMember::query()->pluck('id')->all());
        $this->assertSame([$primarySubscription->getKey()], WorkspaceSubscription::query()->pluck('id')->all());
        $this->assertNull(WorkspaceMember::query()->find($secondaryMembership->getKey()));
        $this->assertNull(WorkspaceSubscription::query()->find($secondarySubscription->getKey()));

        $allMembershipWorkspaceIds = WorkspaceMember::runWithoutWorkspaceScopeFor(
            'internal workspace membership audit',
            fn (): array => WorkspaceMember::query()->orderBy('workspace_id')->pluck('workspace_id')->all(),
        );
        $allSubscriptionWorkspaceIds = WorkspaceSubscription::runWithoutWorkspaceScopeFor(
            'internal workspace subscription audit',
            fn (): array => WorkspaceSubscription::query()->orderBy('workspace_id')->pluck('workspace_id')->all(),
        );

        $this->assertSame(
            [$primaryWorkspace->getKey(), $secondaryWorkspace->getKey()],
            $allMembershipWorkspaceIds,
        );
        $this->assertSame(
            [$primaryWorkspace->getKey(), $secondaryWorkspace->getKey()],
            $allSubscriptionWorkspaceIds,
        );
    }

    public function test_current_workspace_routes_cannot_resolve_resources_from_another_workspace(): void
    {
        $user = User::factory()->create();
        $primaryWorkspace = $this->createWorkspace('Primary Workspace', $user);
        $secondaryWorkspace = $this->createWorkspace('Secondary Workspace', $user);

        WorkspaceMember::query()->create([
            'workspace_id' => $primaryWorkspace->getKey(),
            'user_id' => $user->getKey(),
            'role' => WorkspaceRole::Admin,
        ]);
        WorkspaceMember::query()->create([
            'workspace_id' => $secondaryWorkspace->getKey(),
            'user_id' => $user->getKey(),
            'role' => WorkspaceRole::Admin,
        ]);

        $user->forceFill([
            'current_workspace_id' => $primaryWorkspace->getKey(),
        ])->save();

        $primaryConnection = $this->createDatabaseConnection($primaryWorkspace, 'Primary DB');
        $secondaryConnection = $this->createDatabaseConnection($secondaryWorkspace, 'Secondary DB');

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/workspaces/current/database-connections')
            ->assertOk()
            ->assertJsonCount(1, 'data.database_connections')
            ->assertJsonPath('data.database_connections.0.id', $primaryConnection->getKey());

        $this->getJson(sprintf('/api/v1/workspaces/current/database-connections/%d', $secondaryConnection->getKey()))
            ->assertNotFound();
    }

    public function test_auth_me_keeps_accessible_memberships_across_workspaces_after_member_scoping(): void
    {
        $user = User::factory()->create();
        $primaryWorkspace = $this->createWorkspace('Primary Workspace', $user);
        $secondaryWorkspace = $this->createWorkspace('Secondary Workspace', $user);
        $planId = Plan::query()->where('code', Plan::CODE_FREE)->value('id');

        WorkspaceMember::query()->create([
            'workspace_id' => $primaryWorkspace->getKey(),
            'user_id' => $user->getKey(),
            'role' => WorkspaceRole::Admin,
        ]);
        WorkspaceMember::query()->create([
            'workspace_id' => $secondaryWorkspace->getKey(),
            'user_id' => $user->getKey(),
            'role' => WorkspaceRole::Viewer,
        ]);

        WorkspaceSubscription::query()->create([
            'workspace_id' => $primaryWorkspace->getKey(),
            'plan_id' => $planId,
            'status' => 'active',
            'seats' => 1,
            'current_period_start' => now(),
            'current_period_end' => now()->addMonth(),
            'cancel_at_period_end' => false,
        ]);
        WorkspaceSubscription::query()->create([
            'workspace_id' => $secondaryWorkspace->getKey(),
            'plan_id' => $planId,
            'status' => 'active',
            'seats' => 1,
            'current_period_start' => now(),
            'current_period_end' => now()->addMonth(),
            'cancel_at_period_end' => false,
        ]);

        $user->forceFill([
            'current_workspace_id' => $primaryWorkspace->getKey(),
        ])->save();

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonCount(2, 'data.account.memberships')
            ->assertJsonPath('data.account.current_workspace.workspace.id', $primaryWorkspace->getKey())
            ->assertJsonPath('data.account.current_workspace.role', WorkspaceRole::Admin->value);

        $membershipWorkspaceIds = collect($response->json('data.account.memberships'))
            ->pluck('workspace.id')
            ->sort()
            ->values()
            ->all();

        $this->assertSame(
            [$primaryWorkspace->getKey(), $secondaryWorkspace->getKey()],
            $membershipWorkspaceIds,
        );
    }

    /**
     * @return array{0: Workspace, 1: Workspace}
     */
    private function createWorkspacePair(): array
    {
        $creator = User::factory()->create();

        return [
            $this->createWorkspace('Workspace Alpha', $creator),
            $this->createWorkspace('Workspace Beta', $creator),
        ];
    }

    private function createWorkspace(string $name, User $creator): Workspace
    {
        return Workspace::query()->create([
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(6)),
            'created_by' => $creator->getKey(),
        ]);
    }

    private function createDatabaseConnection(Workspace $workspace, string $name): DatabaseConnection
    {
        return DatabaseConnection::query()->create([
            'workspace_id' => $workspace->getKey(),
            'name' => $name,
            'driver' => 'postgres',
            'host' => 'db.example.test',
            'port' => 5432,
            'database' => Str::slug($name, '_'),
            'username' => 'backup_user',
            'password' => 'secret',
            'ssl_mode' => 'prefer',
        ]);
    }

    private function createStorageTarget(Workspace $workspace, string $name): StorageTarget
    {
        return StorageTarget::query()->create([
            'workspace_id' => $workspace->getKey(),
            'name' => $name,
            'source' => 'user_provided',
            'provider' => 'minio',
            'bucket' => Str::slug($name).'-bucket',
            'region' => 'eu-central-1',
            'endpoint' => 'https://storage.example.test',
            'access_key' => 'key',
            'secret_key' => 'secret',
            'prefix' => Str::slug($name),
            'is_default' => true,
        ]);
    }
}
