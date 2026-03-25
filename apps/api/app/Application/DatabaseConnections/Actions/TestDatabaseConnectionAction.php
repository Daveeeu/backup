<?php

namespace App\Application\DatabaseConnections\Actions;

use App\Application\Audit\AuditLogService;
use App\Application\DatabaseConnections\Support\DatabaseConnectionTester;
use App\Models\DatabaseConnection;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

class TestDatabaseConnectionAction
{
    public function __construct(
        private readonly DatabaseConnectionTester $tester,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @return array{message: string}
     */
    public function __invoke(User $actor, DatabaseConnection $databaseConnection, Request $request): array
    {
        try {
            $message = ($this->tester)($databaseConnection);

            $this->auditLogService->record(
                event: 'database_connection.connection_tested',
                actor: $actor,
                workspace: $databaseConnection->workspace,
                auditable: $databaseConnection,
                metadata: [
                    'database_connection_id' => $databaseConnection->getKey(),
                    'success' => true,
                ],
                request: $request,
            );

            return [
                'message' => $message,
            ];
        } catch (Throwable $throwable) {
            $this->auditLogService->record(
                event: 'database_connection.connection_tested',
                actor: $actor,
                workspace: $databaseConnection->workspace,
                auditable: $databaseConnection,
                metadata: [
                    'database_connection_id' => $databaseConnection->getKey(),
                    'success' => false,
                ],
                request: $request,
            );

            throw ValidationException::withMessages([
                'connection' => [$throwable->getMessage()],
            ]);
        }
    }
}
