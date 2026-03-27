<?php

use App\Http\Controllers\Api\V1\AgentCredentialController;
use App\Http\Controllers\Api\V1\AgentHeartbeatController;
use App\Http\Controllers\Api\V1\AgentProvisioningController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\Backups\AgentBackupJobController;
use App\Http\Controllers\Api\V1\Backups\BackupJobController;
use App\Http\Controllers\Api\V1\Backups\BackupPolicyController;
use App\Http\Controllers\Api\V1\Backups\WorkspaceBackupArtifactController;
use App\Http\Controllers\Api\V1\CurrentWorkspaceController;
use App\Http\Controllers\Api\V1\DatabaseConnections\DatabaseConnectionController;
use App\Http\Controllers\Api\V1\EmailVerificationController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\Internal\ManagedStorageMonitoringController;
use App\Http\Controllers\Api\V1\Legal\WorkspaceLegalAcceptanceController;
use App\Http\Controllers\Api\V1\Legal\WorkspaceLegalDocumentController;
use App\Http\Controllers\Api\V1\MetaController;
use App\Http\Controllers\Api\V1\Restores\WorkspaceRestoreJobController;
use App\Http\Controllers\Api\V1\StorageTargets\StorageTargetController;
use App\Http\Controllers\Api\V1\StorageTargets\WorkspaceStorageModeController;
use App\Http\Controllers\Api\V1\WorkspaceAgentController;
use App\Http\Controllers\Api\V1\WorkspaceAgentCredentialController;
use App\Http\Controllers\Api\V1\WorkspaceAgentRegistrationController;
use App\Http\Controllers\Api\V1\WorkspaceApiTokenController;
use App\Http\Controllers\Api\V1\WorkspaceController;
use App\Http\Controllers\Api\V1\WorkspaceMemberController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', HealthController::class);
    Route::get('/health/live', [HealthController::class, 'live']);
    Route::get('/health/ready', [HealthController::class, 'ready']);
    Route::get('/meta', MetaController::class);
    Route::post('/agents/register', [AgentProvisioningController::class, 'store'])->middleware('throttle:agent-register');
    Route::post('/agents/check-in', [AgentHeartbeatController::class, 'store'])->middleware('throttle:agent-check-in');
    Route::post('/agents/credentials/rotate', [AgentCredentialController::class, 'rotate'])->middleware('throttle:agent-credential-rotate');
    Route::post('/agents/jobs/poll', [AgentBackupJobController::class, 'poll'])->middleware('throttle:agent-job-poll');
    Route::post('/agents/jobs/{jobPublicId}/start', [AgentBackupJobController::class, 'start'])->middleware('throttle:agent-job-report');
    Route::post('/agents/jobs/{jobPublicId}/secrets', [AgentBackupJobController::class, 'secrets'])->middleware('throttle:agent-job-report');
    Route::post('/agents/jobs/{jobPublicId}/progress', [AgentBackupJobController::class, 'progress'])->middleware('throttle:agent-job-report');
    Route::post('/agents/jobs/{jobPublicId}/artifacts', [AgentBackupJobController::class, 'storeArtifact'])->middleware('throttle:agent-job-report');
    Route::post('/agents/jobs/{jobPublicId}/complete', [AgentBackupJobController::class, 'complete'])->middleware('throttle:agent-job-report');
    Route::post('/agents/jobs/{jobPublicId}/fail', [AgentBackupJobController::class, 'fail'])->middleware('throttle:agent-job-report');

    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
        Route::get('/email/verify/{id}/{hash}', EmailVerificationController::class)
            ->middleware(['signed', 'throttle:6,1'])
            ->name('verification.verify');

        Route::middleware(['auth:sanctum', 'workspace.context', 'machine.scope:workspace.read,workspace.write', 'throttle:workspace-read'])->group(function () {
            Route::get('/me', [AuthController::class, 'me']);
        });

        Route::middleware(['auth:sanctum', 'session.auth', 'workspace.context', 'throttle:workspace-write'])->group(function () {
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::post('/session/refresh', [AuthController::class, 'refresh']);
        });
    });

    Route::middleware(['auth:sanctum', 'session.auth', 'workspace.context', 'throttle:workspace-write'])->group(function () {
        Route::post('/workspaces', [WorkspaceController::class, 'store']);
        Route::put('/workspaces/current', [CurrentWorkspaceController::class, 'update']);
        Route::get('/workspaces/current/api-tokens', [WorkspaceApiTokenController::class, 'index'])
            ->middleware('throttle:workspace-read');
        Route::get('/workspaces/current/agents/{agentPublicId}/credentials', [WorkspaceAgentCredentialController::class, 'index'])
            ->middleware('throttle:workspace-read');
        Route::post('/workspaces/current/api-tokens', [WorkspaceApiTokenController::class, 'store']);
        Route::delete('/workspaces/current/api-tokens/{tokenPublicId}', [WorkspaceApiTokenController::class, 'destroy']);
        Route::post('/workspaces/current/agents/{agentPublicId}/credentials/rotate', [WorkspaceAgentCredentialController::class, 'rotate']);
        Route::post('/workspaces/current/agents/{agentPublicId}/credentials/{credentialPublicId}/revoke', [WorkspaceAgentCredentialController::class, 'revoke']);
        Route::post('/workspaces/current/legal-acceptances', [WorkspaceLegalAcceptanceController::class, 'store']);
        Route::put('/workspaces/current/storage-mode-preference', [WorkspaceStorageModeController::class, 'updatePreference']);
    });

    Route::middleware(['auth:sanctum', 'workspace.context', 'machine.scope:workspace.write', 'throttle:workspace-write'])->group(function () {
        Route::post('/workspaces/current/agent-registrations', [WorkspaceAgentRegistrationController::class, 'store']);
        Route::post('/workspaces/current/backup-policies', [BackupPolicyController::class, 'store']);
        Route::put('/workspaces/current/backup-policies/{backupPolicyId}', [BackupPolicyController::class, 'update']);
        Route::delete('/workspaces/current/backup-policies/{backupPolicyId}', [BackupPolicyController::class, 'destroy']);
        Route::post('/workspaces/current/backup-policies/{backupPolicyId}/run', [BackupPolicyController::class, 'run']);
        Route::post('/workspaces/current/restore-jobs', [WorkspaceRestoreJobController::class, 'store']);
        Route::post('/workspaces/current/restore-jobs/{restoreJobPublicId}/approve', [WorkspaceRestoreJobController::class, 'approve']);
        Route::post('/workspaces/current/restore-jobs/{restoreJobPublicId}/reject', [WorkspaceRestoreJobController::class, 'reject']);
        Route::post('/workspaces/current/storage-targets', [StorageTargetController::class, 'store']);
        Route::put('/workspaces/current/storage-targets/{storageTargetId}', [StorageTargetController::class, 'update']);
        Route::delete('/workspaces/current/storage-targets/{storageTargetId}', [StorageTargetController::class, 'destroy']);
        Route::post('/workspaces/current/storage-targets/{storageTargetId}/test', [StorageTargetController::class, 'test'])
            ->middleware('throttle:resource-connection-test');
        Route::post('/workspaces/current/database-connections', [DatabaseConnectionController::class, 'store']);
        Route::put('/workspaces/current/database-connections/{databaseConnectionId}', [DatabaseConnectionController::class, 'update']);
        Route::delete('/workspaces/current/database-connections/{databaseConnectionId}', [DatabaseConnectionController::class, 'destroy']);
        Route::post('/workspaces/current/database-connections/{databaseConnectionId}/test', [DatabaseConnectionController::class, 'test'])
            ->middleware('throttle:resource-connection-test');
    });

    Route::middleware(['auth:sanctum', 'workspace.context', 'machine.scope:workspace.read,workspace.write', 'throttle:workspace-read'])->group(function () {
        Route::get('/workspaces/current', [CurrentWorkspaceController::class, 'show']);
        Route::get('/workspaces/current/subscription-summary', [CurrentWorkspaceController::class, 'subscriptionSummary']);
        Route::get('/workspaces/current/storage-usage-summary', [CurrentWorkspaceController::class, 'storageUsageSummary']);
        Route::get('/workspaces/current/storage-mode-availability', [WorkspaceStorageModeController::class, 'availability']);
        Route::get('/workspaces/current/managed-storage/onboarding-state', [WorkspaceStorageModeController::class, 'onboardingState']);
        Route::get('/workspaces/current/legal-documents/required', [WorkspaceLegalDocumentController::class, 'index']);
        Route::get('/workspaces/current/legal-documents/{documentCode}', [WorkspaceLegalDocumentController::class, 'show']);
        Route::get('/workspaces/current/legal-acceptances', [WorkspaceLegalAcceptanceController::class, 'index']);
        Route::get('/workspaces/current/members', [WorkspaceMemberController::class, 'index']);
        Route::get('/workspaces/current/agents', [WorkspaceAgentController::class, 'index']);
        Route::get('/workspaces/current/agents/{agentPublicId}', [WorkspaceAgentController::class, 'show']);
        Route::get('/workspaces/current/backup-policies', [BackupPolicyController::class, 'index']);
        Route::get('/workspaces/current/backup-policies/{backupPolicyId}', [BackupPolicyController::class, 'show']);
        Route::get('/workspaces/current/backup-jobs', [BackupJobController::class, 'index']);
        Route::get('/workspaces/current/backup-artifacts/retention-summary', [WorkspaceBackupArtifactController::class, 'retentionSummary']);
        Route::get('/workspaces/current/backup-artifacts/expiring', [WorkspaceBackupArtifactController::class, 'expiring']);
        Route::get('/workspaces/current/backup-artifacts/purge-history', [WorkspaceBackupArtifactController::class, 'purgeHistory']);
        Route::get('/workspaces/current/backup-artifacts', [WorkspaceBackupArtifactController::class, 'index']);
        Route::get('/workspaces/current/restore-jobs', [WorkspaceRestoreJobController::class, 'index']);
        Route::get('/workspaces/current/storage-targets', [StorageTargetController::class, 'index']);
        Route::get('/workspaces/current/storage-targets/{storageTargetId}', [StorageTargetController::class, 'show']);
        Route::get('/workspaces/current/database-connections', [DatabaseConnectionController::class, 'index']);
        Route::get('/workspaces/current/database-connections/{databaseConnectionId}', [DatabaseConnectionController::class, 'show']);
    });

    Route::prefix('internal')
        ->middleware(['auth:sanctum', 'session.auth', 'workspace.context:bypass,platform_internal_monitoring', 'platform.scope:managed_storage.read', 'throttle:workspace-read'])
        ->group(function () {
            Route::get('/managed-storage/overview', [ManagedStorageMonitoringController::class, 'overview']);
            Route::get('/managed-storage/workspaces', [ManagedStorageMonitoringController::class, 'workspaces']);
            Route::get('/managed-storage/usage-leaderboard', [ManagedStorageMonitoringController::class, 'usageLeaderboard']);
            Route::get('/managed-storage/acceptance-summary', [ManagedStorageMonitoringController::class, 'acceptanceSummary']);
            Route::get('/managed-storage/expiring-artifacts', [ManagedStorageMonitoringController::class, 'expiringArtifacts']);
            Route::get('/managed-storage/purge-queue', [ManagedStorageMonitoringController::class, 'purgeQueue']);
            Route::get('/managed-storage/audit-summary', [ManagedStorageMonitoringController::class, 'auditSummary']);
        });
});
