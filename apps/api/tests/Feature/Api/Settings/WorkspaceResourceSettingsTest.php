<?php

namespace Tests\Feature\Api\Settings;

use App\Application\DatabaseConnections\Support\DatabaseConnectionTester;
use App\Application\Infrastructure\Networking\NetworkAddressResolver;
use App\Application\StorageTargets\Support\StorageTargetConnectionTester;
use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Models\DatabaseConnection;
use App\Models\StorageTarget;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use Tests\TestCase;

class WorkspaceResourceSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_operator_can_crud_storage_targets_and_secrets_stay_masked(): void
    {
        [$user, $workspace] = $this->createWorkspaceUser(WorkspaceRole::Operator);

        Sanctum::actingAs($user);

        $createResponse = $this->postJson('/api/v1/workspaces/current/storage-targets', [
            'name' => 'Primary bucket',
            'provider' => 's3',
            'bucket' => 'workspace-primary',
            'region' => 'eu-central-1',
            'endpoint' => null,
            'access_key' => 'AKIAEXAMPLE',
            'secret_key' => 'super-secret-value',
            'prefix' => 'workspace-a',
            'is_default' => false,
        ]);

        $storageTargetId = $createResponse->json('data.storage_target.id');

        $createResponse
            ->assertCreated()
            ->assertJsonPath('data.storage_target.name', 'Primary bucket')
            ->assertJsonPath('data.storage_target.is_default', true)
            ->assertJsonPath('data.storage_target.has_access_key', true)
            ->assertJsonPath('data.storage_target.has_secret_key', true)
            ->assertJsonMissingPath('data.storage_target.access_key')
            ->assertJsonMissingPath('data.storage_target.secret_key');

        $this->assertDatabaseHas('storage_targets', [
            'id' => $storageTargetId,
            'workspace_id' => $workspace->getKey(),
            'name' => 'Primary bucket',
            'is_default' => true,
        ]);

        $secondTargetResponse = $this->postJson('/api/v1/workspaces/current/storage-targets', [
            'name' => 'Secondary MinIO',
            'provider' => 'minio',
            'bucket' => 'tenant-bucket',
            'region' => 'us-east-1',
            'endpoint' => 'https://minio.example.test',
            'access_key' => 'MINIOUSER',
            'secret_key' => 'MINIOPASSWORD',
            'prefix' => 'backup',
            'is_default' => true,
        ])->assertCreated();

        $secondTargetId = $secondTargetResponse->json('data.storage_target.id');

        $this->assertDatabaseHas('storage_targets', [
            'id' => $storageTargetId,
            'is_default' => false,
        ]);

        $this->assertDatabaseHas('storage_targets', [
            'id' => $secondTargetId,
            'is_default' => true,
        ]);

        $this->putJson('/api/v1/workspaces/current/storage-targets/'.$storageTargetId, [
            'name' => 'Primary bucket updated',
            'provider' => 's3',
            'bucket' => 'workspace-primary',
            'region' => 'eu-central-1',
            'endpoint' => null,
            'access_key' => '',
            'secret_key' => '',
            'prefix' => 'workspace-a/updated',
            'is_default' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.storage_target.name', 'Primary bucket updated')
            ->assertJsonPath('data.storage_target.prefix', 'workspace-a/updated')
            ->assertJsonPath('data.storage_target.is_default', true);

        $this->getJson('/api/v1/workspaces/current/storage-targets')
            ->assertOk()
            ->assertJsonCount(2, 'data.storage_targets');

        $this->deleteJson('/api/v1/workspaces/current/storage-targets/'.$secondTargetId)
            ->assertOk()
            ->assertJsonPath('message', 'Storage target deleted successfully.');

        $this->assertDatabaseMissing('storage_targets', [
            'id' => $secondTargetId,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'actor_id' => $user->getKey(),
            'event' => 'storage_target.created',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'actor_id' => $user->getKey(),
            'event' => 'storage_target.updated',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'actor_id' => $user->getKey(),
            'event' => 'storage_target.deleted',
        ]);
    }

    public function test_storage_target_connection_test_uses_tester_and_viewer_cannot_mutate(): void
    {
        [$operator, $workspace] = $this->createWorkspaceUser(WorkspaceRole::Operator);
        [$viewer] = $this->createWorkspaceUser(WorkspaceRole::Viewer, $workspace);

        $storageTarget = StorageTarget::query()->create([
            'workspace_id' => $workspace->getKey(),
            'name' => 'Workspace bucket',
            'provider' => 's3',
            'bucket' => 'workspace-bucket',
            'region' => 'eu-central-1',
            'endpoint' => 'https://storage.example.com',
            'access_key' => 'AKIATEST',
            'secret_key' => 'top-secret',
            'is_default' => true,
        ]);

        $this->mock(StorageTargetConnectionTester::class, function (MockInterface $mock): void {
            $mock->shouldReceive('__invoke')
                ->once()
                ->andReturn('Storage target connection verified successfully.');
        });

        Sanctum::actingAs($operator);

        $this->postJson('/api/v1/workspaces/current/storage-targets/'.$storageTarget->getKey().'/test')
            ->assertOk()
            ->assertJsonPath('data.result.message', 'Storage target connection verified successfully.');

        Sanctum::actingAs($viewer);

        $this->postJson('/api/v1/workspaces/current/storage-targets', [
            'name' => 'Viewer bucket',
            'provider' => 's3',
            'bucket' => 'viewer-bucket',
            'region' => 'eu-central-1',
            'access_key' => 'KEY',
            'secret_key' => 'SECRET',
        ])->assertForbidden();
    }

    public function test_storage_target_connection_test_blocks_private_endpoint_targets(): void
    {
        [$operator, $workspace] = $this->createWorkspaceUser(WorkspaceRole::Operator);

        $storageTarget = StorageTarget::query()->create([
            'workspace_id' => $workspace->getKey(),
            'name' => 'Internal MinIO',
            'provider' => 'minio',
            'bucket' => 'workspace-bucket',
            'region' => 'eu-central-1',
            'endpoint' => 'https://minio.internal',
            'access_key' => 'AKIATEST',
            'secret_key' => 'top-secret',
            'is_default' => true,
        ]);

        Sanctum::actingAs($operator);

        $this->postJson('/api/v1/workspaces/current/storage-targets/'.$storageTarget->getKey().'/test')
            ->assertStatus(422)
            ->assertJsonPath('errors.connection.0', 'Connection tests do not allow the host "minio.internal".');

        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'actor_id' => $operator->getKey(),
            'event' => 'storage_target.connection_tested',
        ]);
    }

    public function test_storage_target_connection_test_blocks_mixed_public_and_private_dns_resolution_sets(): void
    {
        [$operator, $workspace] = $this->createWorkspaceUser(WorkspaceRole::Operator);

        $this->app->bind(NetworkAddressResolver::class, fn (): FeatureTestNetworkAddressResolver => new FeatureTestNetworkAddressResolver([
            'storage.example.com' => ['93.184.216.34', '10.20.30.40'],
        ]));

        $storageTarget = StorageTarget::query()->create([
            'workspace_id' => $workspace->getKey(),
            'name' => 'Rebinding candidate',
            'provider' => 's3',
            'bucket' => 'workspace-bucket',
            'region' => 'eu-central-1',
            'endpoint' => 'https://storage.example.com',
            'access_key' => 'AKIATEST',
            'secret_key' => 'top-secret',
            'is_default' => true,
        ]);

        Sanctum::actingAs($operator);

        $this->postJson('/api/v1/workspaces/current/storage-targets/'.$storageTarget->getKey().'/test')
            ->assertStatus(422)
            ->assertJsonPath(
                'errors.connection.0',
                'Connection tests do not allow "storage.example.com" because it resolves to a private or reserved IP address.',
            );
    }

    public function test_free_plan_blocks_creating_storage_targets_beyond_limit(): void
    {
        [$user] = $this->createWorkspaceUser(WorkspaceRole::Operator);

        Sanctum::actingAs($user);

        foreach ([1, 2] as $index) {
            $this->postJson('/api/v1/workspaces/current/storage-targets', [
                'name' => "Storage {$index}",
                'provider' => 's3',
                'bucket' => "bucket-{$index}",
                'region' => 'eu-central-1',
                'access_key' => 'ACCESSKEY',
                'secret_key' => 'SECRETKEY',
            ])->assertCreated();
        }

        $this->postJson('/api/v1/workspaces/current/storage-targets', [
            'name' => 'Storage overflow',
            'provider' => 'minio',
            'bucket' => 'bucket-overflow',
            'region' => 'eu-central-1',
            'endpoint' => 'https://minio.example.test',
            'access_key' => 'ACCESSKEY',
            'secret_key' => 'SECRETKEY',
        ])
            ->assertStatus(422)
            ->assertJsonPath('meta.code', 'workspace_limit_exceeded')
            ->assertJsonPath('meta.metric', 'storage_targets');
    }

    public function test_operator_can_crud_database_connections_and_password_stays_masked(): void
    {
        [$user, $workspace] = $this->createWorkspaceUser(WorkspaceRole::Operator);

        Sanctum::actingAs($user);

        $createResponse = $this->postJson('/api/v1/workspaces/current/database-connections', [
            'name' => 'Primary PostgreSQL',
            'driver' => 'postgres',
            'host' => 'db.internal',
            'port' => 5432,
            'database' => 'platform',
            'username' => 'backup_user',
            'password' => 'super-secret-db-password',
            'ssl_mode' => 'require',
        ]);

        $databaseConnectionId = $createResponse->json('data.database_connection.id');

        $createResponse
            ->assertCreated()
            ->assertJsonPath('data.database_connection.driver', 'postgres')
            ->assertJsonPath('data.database_connection.has_password', true)
            ->assertJsonMissingPath('data.database_connection.password');

        $this->assertDatabaseHas('database_connections', [
            'id' => $databaseConnectionId,
            'workspace_id' => $workspace->getKey(),
            'host' => 'db.internal',
        ]);

        $this->putJson('/api/v1/workspaces/current/database-connections/'.$databaseConnectionId, [
            'name' => 'Primary MySQL',
            'driver' => 'mysql',
            'host' => 'mysql.internal',
            'port' => 3306,
            'database' => 'platform',
            'username' => 'backup_user',
            'password' => '',
            'ssl_mode' => 'preferred',
        ])
            ->assertOk()
            ->assertJsonPath('data.database_connection.driver', 'mysql')
            ->assertJsonPath('data.database_connection.has_password', true);

        $this->getJson('/api/v1/workspaces/current/database-connections')
            ->assertOk()
            ->assertJsonCount(1, 'data.database_connections');

        $this->deleteJson('/api/v1/workspaces/current/database-connections/'.$databaseConnectionId)
            ->assertOk()
            ->assertJsonPath('message', 'Database connection deleted successfully.');

        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'actor_id' => $user->getKey(),
            'event' => 'database_connection.created',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'actor_id' => $user->getKey(),
            'event' => 'database_connection.updated',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'actor_id' => $user->getKey(),
            'event' => 'database_connection.deleted',
        ]);
    }

    public function test_database_connection_test_endpoint_uses_tester(): void
    {
        [$user, $workspace] = $this->createWorkspaceUser(WorkspaceRole::Operator);

        $databaseConnection = DatabaseConnection::query()->create([
            'workspace_id' => $workspace->getKey(),
            'name' => 'Analytics replica',
            'driver' => 'postgres',
            'host' => 'analytics.example.com',
            'port' => 5432,
            'database' => 'analytics',
            'username' => 'analytics_user',
            'password' => 'analytics-secret',
            'ssl_mode' => null,
        ]);

        $this->mock(DatabaseConnectionTester::class, function (MockInterface $mock): void {
            $mock->shouldReceive('__invoke')
                ->once()
                ->andReturn('Database connection verified successfully.');
        });

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/workspaces/current/database-connections/'.$databaseConnection->getKey().'/test')
            ->assertOk()
            ->assertJsonPath('data.result.message', 'Database connection verified successfully.');

        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'actor_id' => $user->getKey(),
            'event' => 'database_connection.connection_tested',
        ]);
    }

    public function test_database_connection_test_endpoint_blocks_private_ip_targets(): void
    {
        [$user, $workspace] = $this->createWorkspaceUser(WorkspaceRole::Operator);

        $databaseConnection = DatabaseConnection::query()->create([
            'workspace_id' => $workspace->getKey(),
            'name' => 'Loopback replica',
            'driver' => 'postgres',
            'host' => '127.0.0.1',
            'port' => 5432,
            'database' => 'analytics',
            'username' => 'analytics_user',
            'password' => 'analytics-secret',
            'ssl_mode' => null,
        ]);

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/workspaces/current/database-connections/'.$databaseConnection->getKey().'/test')
            ->assertStatus(422)
            ->assertJsonPath(
                'errors.connection.0',
                'Connection tests do not allow "127.0.0.1" because it resolves to a private or reserved IP address.',
            );

        $this->assertDatabaseHas('audit_logs', [
            'workspace_id' => $workspace->getKey(),
            'actor_id' => $user->getKey(),
            'event' => 'database_connection.connection_tested',
        ]);
    }

    public function test_database_connection_test_endpoint_blocks_mixed_public_and_private_dns_resolution_sets(): void
    {
        [$user, $workspace] = $this->createWorkspaceUser(WorkspaceRole::Operator);

        $this->app->bind(NetworkAddressResolver::class, fn (): FeatureTestNetworkAddressResolver => new FeatureTestNetworkAddressResolver([
            'analytics.example.com' => ['93.184.216.34', '10.20.30.40'],
        ]));

        $databaseConnection = DatabaseConnection::query()->create([
            'workspace_id' => $workspace->getKey(),
            'name' => 'Analytics replica',
            'driver' => 'postgres',
            'host' => 'analytics.example.com',
            'port' => 5432,
            'database' => 'analytics',
            'username' => 'analytics_user',
            'password' => 'analytics-secret',
            'ssl_mode' => 'prefer',
        ]);

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/workspaces/current/database-connections/'.$databaseConnection->getKey().'/test')
            ->assertStatus(422)
            ->assertJsonPath(
                'errors.connection.0',
                'Connection tests do not allow "analytics.example.com" because it resolves to a private or reserved IP address.',
            );
    }

    public function test_free_plan_blocks_creating_database_connections_beyond_limit(): void
    {
        [$user] = $this->createWorkspaceUser(WorkspaceRole::Operator);

        Sanctum::actingAs($user);

        foreach ([1, 2, 3] as $index) {
            $this->postJson('/api/v1/workspaces/current/database-connections', [
                'name' => "Database {$index}",
                'driver' => 'postgres',
                'host' => "db-{$index}.internal",
                'port' => 5432,
                'database' => "app_{$index}",
                'username' => 'backup_user',
                'password' => 'secret-password',
                'ssl_mode' => 'prefer',
            ])->assertCreated();
        }

        $this->postJson('/api/v1/workspaces/current/database-connections', [
            'name' => 'Database overflow',
            'driver' => 'mysql',
            'host' => 'db-overflow.internal',
            'port' => 3306,
            'database' => 'overflow',
            'username' => 'backup_user',
            'password' => 'secret-password',
            'ssl_mode' => 'preferred',
        ])
            ->assertStatus(422)
            ->assertJsonPath('meta.code', 'workspace_limit_exceeded')
            ->assertJsonPath('meta.metric', 'database_connections');
    }

    /**
     * @return array{0: User, 1: Workspace}
     */
    private function createWorkspaceUser(WorkspaceRole $role, ?Workspace $workspace = null): array
    {
        $user = User::factory()->create();
        $workspace ??= Workspace::query()->create([
            'name' => 'Northstar Workspace',
            'slug' => 'northstar-workspace-'.$user->getKey(),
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

class FeatureTestNetworkAddressResolver implements NetworkAddressResolver
{
    /**
     * @param  array<string, list<string>>  $records
     */
    public function __construct(
        private readonly array $records,
    ) {}

    public function resolve(string $host): array
    {
        return $this->records[$host] ?? [];
    }
}
