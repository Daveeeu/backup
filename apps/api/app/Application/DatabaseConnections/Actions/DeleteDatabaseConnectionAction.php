<?php

namespace App\Application\DatabaseConnections\Actions;

use App\Application\Audit\AuditLogService;
use App\Models\DatabaseConnection;
use App\Models\User;
use Illuminate\Http\Request;

class DeleteDatabaseConnectionAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function __invoke(User $actor, DatabaseConnection $databaseConnection, Request $request): void
    {
        $this->auditLogService->record(
            event: 'database_connection.deleted',
            actor: $actor,
            workspace: $databaseConnection->workspace,
            auditable: $databaseConnection,
            metadata: [
                'database_connection_id' => $databaseConnection->getKey(),
                'driver' => $databaseConnection->driver->value,
                'host' => $databaseConnection->host,
                'database' => $databaseConnection->database,
            ],
            request: $request,
        );

        $databaseConnection->delete();
    }
}
