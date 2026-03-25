<?php

namespace App\Http\Controllers\Api\V1\StorageTargets;

use App\Application\StorageTargets\Actions\DeleteStorageTargetAction;
use App\Application\StorageTargets\Actions\TestStorageTargetConnectionAction;
use App\Application\StorageTargets\Actions\UpsertStorageTargetAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorageTargets\StoreStorageTargetRequest;
use App\Http\Requests\Api\V1\StorageTargets\UpdateStorageTargetRequest;
use App\Http\Resources\Api\V1\StorageTargetResource;
use App\Models\StorageTarget;
use App\Models\Workspace;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class StorageTargetController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $workspace = $this->currentWorkspace($request);

        $this->authorize('viewAny', [StorageTarget::class, $workspace]);

        return ApiResponse::success(
            data: [
                'storage_targets' => StorageTargetResource::collection(
                    $workspace->storageTargets()->latest()->get()
                ),
            ],
            message: 'Storage targets retrieved.',
        );
    }

    public function store(
        StoreStorageTargetRequest $request,
        UpsertStorageTargetAction $upsertStorageTarget,
    ): JsonResponse {
        $workspace = $this->currentWorkspace($request);

        $this->authorize('create', [StorageTarget::class, $workspace]);

        $storageTarget = $upsertStorageTarget(
            actor: $request->user(),
            workspace: $workspace,
            attributes: $request->validated(),
            request: $request,
        );

        return ApiResponse::success(
            data: [
                'storage_target' => new StorageTargetResource($storageTarget),
            ],
            message: 'Storage target created successfully.',
            status: 201,
        );
    }

    public function show(Request $request, int $storageTargetId): JsonResponse
    {
        $storageTarget = $this->storageTarget($request, $storageTargetId);

        $this->authorize('view', $storageTarget);

        return ApiResponse::success(
            data: [
                'storage_target' => new StorageTargetResource($storageTarget),
            ],
            message: 'Storage target retrieved.',
        );
    }

    public function update(
        UpdateStorageTargetRequest $request,
        int $storageTargetId,
        UpsertStorageTargetAction $upsertStorageTarget,
    ): JsonResponse {
        $workspace = $this->currentWorkspace($request);
        $storageTarget = $this->storageTarget($request, $storageTargetId);

        $this->authorize('update', $storageTarget);

        $storageTarget = $upsertStorageTarget(
            actor: $request->user(),
            workspace: $workspace,
            attributes: $request->validated(),
            request: $request,
            storageTarget: $storageTarget,
        );

        return ApiResponse::success(
            data: [
                'storage_target' => new StorageTargetResource($storageTarget),
            ],
            message: 'Storage target updated successfully.',
        );
    }

    public function destroy(
        Request $request,
        int $storageTargetId,
        DeleteStorageTargetAction $deleteStorageTarget,
    ): JsonResponse {
        $storageTarget = $this->storageTarget($request, $storageTargetId);

        $this->authorize('delete', $storageTarget);

        $deleteStorageTarget($request->user(), $storageTarget, $request);

        return ApiResponse::success(
            message: 'Storage target deleted successfully.',
        );
    }

    public function test(
        Request $request,
        int $storageTargetId,
        TestStorageTargetConnectionAction $testStorageTargetConnection,
    ): JsonResponse {
        $storageTarget = $this->storageTarget($request, $storageTargetId);

        $this->authorize('testConnection', $storageTarget);

        $result = $testStorageTargetConnection($request->user(), $storageTarget, $request);

        return ApiResponse::success(
            data: [
                'result' => $result,
            ],
            message: 'Storage target connection test completed.',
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

    private function storageTarget(Request $request, int $storageTargetId): StorageTarget
    {
        return $this->currentWorkspace($request)
            ->storageTargets()
            ->findOrFail($storageTargetId);
    }
}
