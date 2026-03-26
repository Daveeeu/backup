<?php

namespace App\Application\DatabaseConnections\Actions;

use App\Application\Audit\AuditLogService;
use App\Application\Subscriptions\Services\WorkspaceLimitEnforcer;
use App\Models\DatabaseConnection;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UpsertDatabaseConnectionAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly WorkspaceLimitEnforcer $workspaceLimitEnforcer,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __invoke(
        User $actor,
        Workspace $workspace,
        array $attributes,
        Request $request,
        ?DatabaseConnection $databaseConnection = null,
    ): DatabaseConnection {
        $databaseConnection ??= new DatabaseConnection([
            'workspace_id' => $workspace->getKey(),
        ]);

        return DB::transaction(function () use ($actor, $workspace, $attributes, $request, $databaseConnection): DatabaseConnection {
            $isCreating = ! $databaseConnection->exists;

            if ($isCreating) {
                $this->workspaceLimitEnforcer->ensureDatabaseConnectionSlotAvailable($workspace);
            }

            $databaseConnection->fill([
                'workspace_id' => $workspace->getKey(),
                'name' => trim((string) $attributes['name']),
                'driver' => $attributes['driver'],
                'host' => trim((string) $attributes['host']),
                'port' => (int) $attributes['port'],
                'database' => trim((string) $attributes['database']),
                'username' => trim((string) $attributes['username']),
                'ssl_mode' => $this->nullableTrim($attributes['ssl_mode'] ?? null),
            ]);

            if ($isCreating || $this->hasNonEmptyString($attributes, 'password')) {
                $databaseConnection->password = trim((string) $attributes['password']);
            }

            $databaseConnection->save();

            $databaseConnection = $databaseConnection->fresh();

            $this->auditLogService->record(
                event: $isCreating ? 'database_connection.created' : 'database_connection.updated',
                actor: $actor,
                workspace: $workspace,
                auditable: $databaseConnection,
                metadata: [
                    'database_connection_id' => $databaseConnection->getKey(),
                    'driver' => $databaseConnection->driver->value,
                    'host' => $databaseConnection->host,
                    'database' => $databaseConnection->database,
                ],
                request: $request,
            );

            return $databaseConnection;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function hasNonEmptyString(array $attributes, string $key): bool
    {
        return array_key_exists($key, $attributes)
            && is_string($attributes[$key])
            && trim($attributes[$key]) !== '';
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value !== '' ? $value : null;
    }
}
