<?php

namespace App\Http\Controllers\Api\V1\DatabaseConnections;

use App\Application\DatabaseConnections\Actions\DeleteDatabaseConnectionAction;
use App\Application\DatabaseConnections\Actions\TestDatabaseConnectionAction;
use App\Application\DatabaseConnections\Actions\UpsertDatabaseConnectionAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\DatabaseConnections\StoreDatabaseConnectionRequest;
use App\Http\Requests\Api\V1\DatabaseConnections\UpdateDatabaseConnectionRequest;
use App\Http\Resources\Api\V1\DatabaseConnectionResource;
use App\Models\DatabaseConnection;
use App\Models\Workspace;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class DatabaseConnectionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $workspace = $this->currentWorkspace($request);

        $this->authorize('viewAny', [DatabaseConnection::class, $workspace]);

        return ApiResponse::success(
            data: [
                'database_connections' => DatabaseConnectionResource::collection(
                    $workspace->databaseConnections()->latest()->get()
                ),
            ],
            message: 'Database connections retrieved.',
        );
    }

    public function store(
        StoreDatabaseConnectionRequest $request,
        UpsertDatabaseConnectionAction $upsertDatabaseConnection,
    ): JsonResponse {
        $workspace = $this->currentWorkspace($request);

        $this->authorize('create', [DatabaseConnection::class, $workspace]);

        $databaseConnection = $upsertDatabaseConnection(
            actor: $request->user(),
            workspace: $workspace,
            attributes: $request->validated(),
            request: $request,
        );

        return ApiResponse::success(
            data: [
                'database_connection' => new DatabaseConnectionResource($databaseConnection),
            ],
            message: 'Database connection created successfully.',
            status: 201,
        );
    }

    public function show(Request $request, int $databaseConnectionId): JsonResponse
    {
        $databaseConnection = $this->databaseConnection($request, $databaseConnectionId);

        $this->authorize('view', $databaseConnection);

        return ApiResponse::success(
            data: [
                'database_connection' => new DatabaseConnectionResource($databaseConnection),
            ],
            message: 'Database connection retrieved.',
        );
    }

    public function update(
        UpdateDatabaseConnectionRequest $request,
        int $databaseConnectionId,
        UpsertDatabaseConnectionAction $upsertDatabaseConnection,
    ): JsonResponse {
        $workspace = $this->currentWorkspace($request);
        $databaseConnection = $this->databaseConnection($request, $databaseConnectionId);

        $this->authorize('update', $databaseConnection);

        $databaseConnection = $upsertDatabaseConnection(
            actor: $request->user(),
            workspace: $workspace,
            attributes: $request->validated(),
            request: $request,
            databaseConnection: $databaseConnection,
        );

        return ApiResponse::success(
            data: [
                'database_connection' => new DatabaseConnectionResource($databaseConnection),
            ],
            message: 'Database connection updated successfully.',
        );
    }

    public function destroy(
        Request $request,
        int $databaseConnectionId,
        DeleteDatabaseConnectionAction $deleteDatabaseConnection,
    ): JsonResponse {
        $databaseConnection = $this->databaseConnection($request, $databaseConnectionId);

        $this->authorize('delete', $databaseConnection);

        $deleteDatabaseConnection($request->user(), $databaseConnection, $request);

        return ApiResponse::success(
            message: 'Database connection deleted successfully.',
        );
    }

    public function test(
        Request $request,
        int $databaseConnectionId,
        TestDatabaseConnectionAction $testDatabaseConnection,
    ): JsonResponse {
        $databaseConnection = $this->databaseConnection($request, $databaseConnectionId);

        $this->authorize('testConnection', $databaseConnection);

        $result = $testDatabaseConnection($request->user(), $databaseConnection, $request);

        return ApiResponse::success(
            data: [
                'result' => $result,
            ],
            message: 'Database connection test completed.',
        );
    }

    private function currentWorkspace(Request $request): Workspace
    {
        $workspace = $request->user()->load('currentWorkspace')->currentWorkspace;

        if ($workspace === null) {
            throw new HttpException(409, 'No active workspace selected.');
        }

        return $workspace;
    }

    private function databaseConnection(Request $request, int $databaseConnectionId): DatabaseConnection
    {
        return $this->currentWorkspace($request)
            ->databaseConnections()
            ->findOrFail($databaseConnectionId);
    }
}
