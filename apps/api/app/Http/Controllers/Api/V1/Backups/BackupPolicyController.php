<?php

namespace App\Http\Controllers\Api\V1\Backups;

use App\Application\Backups\Actions\CreateBackupJobAction;
use App\Application\Backups\Actions\DeleteBackupPolicyAction;
use App\Application\Backups\Actions\UpsertBackupPolicyAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Backups\StoreBackupPolicyRequest;
use App\Http\Requests\Api\V1\Backups\UpdateBackupPolicyRequest;
use App\Http\Resources\Api\V1\BackupJobResource;
use App\Http\Resources\Api\V1\BackupPolicyResource;
use App\Models\BackupPolicy;
use App\Models\Workspace;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class BackupPolicyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $workspace = $this->currentWorkspace($request);

        $this->authorize('viewAny', [BackupPolicy::class, $workspace]);

        return ApiResponse::success(
            data: [
                'backup_policies' => BackupPolicyResource::collection(
                    $workspace->backupPolicies()
                        ->with(['agent', 'databaseConnection', 'storageTarget'])
                        ->latest()
                        ->get()
                ),
            ],
            message: 'Backup policies retrieved.',
        );
    }

    public function store(
        StoreBackupPolicyRequest $request,
        UpsertBackupPolicyAction $upsertBackupPolicy,
    ): JsonResponse {
        $workspace = $this->currentWorkspace($request);

        $this->authorize('create', [BackupPolicy::class, $workspace]);

        $backupPolicy = $upsertBackupPolicy(
            actor: $request->user(),
            workspace: $workspace,
            attributes: $request->validated(),
            request: $request,
        );

        return ApiResponse::success(
            data: [
                'backup_policy' => new BackupPolicyResource($backupPolicy),
            ],
            message: 'Backup policy created successfully.',
            status: 201,
        );
    }

    public function show(Request $request, int $backupPolicyId): JsonResponse
    {
        $backupPolicy = $this->backupPolicy($request, $backupPolicyId);

        $this->authorize('view', $backupPolicy);

        return ApiResponse::success(
            data: [
                'backup_policy' => new BackupPolicyResource($backupPolicy),
            ],
            message: 'Backup policy retrieved.',
        );
    }

    public function update(
        UpdateBackupPolicyRequest $request,
        int $backupPolicyId,
        UpsertBackupPolicyAction $upsertBackupPolicy,
    ): JsonResponse {
        $workspace = $this->currentWorkspace($request);
        $backupPolicy = $this->backupPolicy($request, $backupPolicyId);

        $this->authorize('update', $backupPolicy);

        $backupPolicy = $upsertBackupPolicy(
            actor: $request->user(),
            workspace: $workspace,
            attributes: $request->validated(),
            request: $request,
            backupPolicy: $backupPolicy,
        );

        return ApiResponse::success(
            data: [
                'backup_policy' => new BackupPolicyResource($backupPolicy),
            ],
            message: 'Backup policy updated successfully.',
        );
    }

    public function destroy(
        Request $request,
        int $backupPolicyId,
        DeleteBackupPolicyAction $deleteBackupPolicy,
    ): JsonResponse {
        $backupPolicy = $this->backupPolicy($request, $backupPolicyId);

        $this->authorize('delete', $backupPolicy);

        $deleteBackupPolicy($request->user(), $backupPolicy, $request);

        return ApiResponse::success(
            message: 'Backup policy deleted successfully.',
        );
    }

    public function run(
        Request $request,
        int $backupPolicyId,
        CreateBackupJobAction $createBackupJob,
    ): JsonResponse {
        $backupPolicy = $this->backupPolicy($request, $backupPolicyId);

        $this->authorize('run', $backupPolicy);

        $backupJob = $createBackupJob->manual($backupPolicy, $request->user(), $request);

        return ApiResponse::success(
            data: [
                'backup_job' => new BackupJobResource(
                    $backupJob->loadMissing(['policy', 'agent', 'attempts', 'artifacts'])
                ),
            ],
            message: 'Backup job queued successfully.',
            status: 201,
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

    private function backupPolicy(Request $request, int $backupPolicyId): BackupPolicy
    {
        return $this->currentWorkspace($request)
            ->backupPolicies()
            ->with(['agent', 'databaseConnection', 'storageTarget'])
            ->findOrFail($backupPolicyId);
    }
}
