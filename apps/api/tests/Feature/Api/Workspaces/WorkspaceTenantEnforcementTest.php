<?php

namespace Tests\Feature\Api\Workspaces;

use App\Application\Workspaces\Support\CurrentWorkspaceContext;
use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Models\DatabaseConnection;
use App\Models\StorageTarget;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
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
        $allIds = DatabaseConnection::runWithoutWorkspaceScope(
            fn (): array => DatabaseConnection::query()->orderBy('id')->pluck('id')->all()
        );

        $this->assertSame([$primaryConnection->getKey()], $visibleIds);
        $this->assertSame(
            [$primaryConnection->getKey(), $secondaryConnection->getKey()],
            $allIds,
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
