<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\AgentHeartbeatController;
use App\Http\Controllers\Api\V1\AgentProvisioningController;
use App\Http\Controllers\Api\V1\CurrentWorkspaceController;
use App\Http\Controllers\Api\V1\DatabaseConnections\DatabaseConnectionController;
use App\Http\Controllers\Api\V1\EmailVerificationController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\MetaController;
use App\Http\Controllers\Api\V1\StorageTargets\StorageTargetController;
use App\Http\Controllers\Api\V1\WorkspaceAgentController;
use App\Http\Controllers\Api\V1\WorkspaceAgentRegistrationController;
use App\Http\Controllers\Api\V1\WorkspaceController;
use App\Http\Controllers\Api\V1\WorkspaceMemberController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', HealthController::class);
    Route::get('/meta', MetaController::class);
    Route::post('/agents/register', [AgentProvisioningController::class, 'store'])->middleware('throttle:agent-register');
    Route::post('/agents/check-in', [AgentHeartbeatController::class, 'store'])->middleware('throttle:agent-check-in');

    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
        Route::get('/email/verify/{id}/{hash}', EmailVerificationController::class)
            ->middleware(['signed', 'throttle:6,1'])
            ->name('verification.verify');

        Route::middleware('auth:sanctum')->group(function () {
            Route::get('/me', [AuthController::class, 'me']);
            Route::post('/logout', [AuthController::class, 'logout']);
        });
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/workspaces', [WorkspaceController::class, 'store']);
        Route::get('/workspaces/current', [CurrentWorkspaceController::class, 'show']);
        Route::put('/workspaces/current', [CurrentWorkspaceController::class, 'update']);
        Route::get('/workspaces/current/members', [WorkspaceMemberController::class, 'index']);
        Route::post('/workspaces/current/agent-registrations', [WorkspaceAgentRegistrationController::class, 'store']);
        Route::get('/workspaces/current/agents/{agentPublicId}', [WorkspaceAgentController::class, 'show']);
        Route::get('/workspaces/current/storage-targets', [StorageTargetController::class, 'index']);
        Route::post('/workspaces/current/storage-targets', [StorageTargetController::class, 'store']);
        Route::get('/workspaces/current/storage-targets/{storageTargetId}', [StorageTargetController::class, 'show']);
        Route::put('/workspaces/current/storage-targets/{storageTargetId}', [StorageTargetController::class, 'update']);
        Route::delete('/workspaces/current/storage-targets/{storageTargetId}', [StorageTargetController::class, 'destroy']);
        Route::post('/workspaces/current/storage-targets/{storageTargetId}/test', [StorageTargetController::class, 'test'])
            ->middleware('throttle:resource-connection-test');
        Route::get('/workspaces/current/database-connections', [DatabaseConnectionController::class, 'index']);
        Route::post('/workspaces/current/database-connections', [DatabaseConnectionController::class, 'store']);
        Route::get('/workspaces/current/database-connections/{databaseConnectionId}', [DatabaseConnectionController::class, 'show']);
        Route::put('/workspaces/current/database-connections/{databaseConnectionId}', [DatabaseConnectionController::class, 'update']);
        Route::delete('/workspaces/current/database-connections/{databaseConnectionId}', [DatabaseConnectionController::class, 'destroy']);
        Route::post('/workspaces/current/database-connections/{databaseConnectionId}/test', [DatabaseConnectionController::class, 'test'])
            ->middleware('throttle:resource-connection-test');
    });
});
