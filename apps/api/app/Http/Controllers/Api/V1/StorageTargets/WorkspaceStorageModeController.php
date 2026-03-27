<?php

namespace App\Http\Controllers\Api\V1\StorageTargets;

use App\Application\StorageTargets\Services\WorkspaceStorageModeService;
use App\Application\Workspaces\Actions\UpdateWorkspaceStorageModePreferenceAction;
use App\Domain\StorageAccounting\Enums\StorageMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Workspaces\UpdateWorkspaceStorageModePreferenceRequest;
use App\Http\Resources\Api\V1\WorkspaceContextResource;
use App\Models\Workspace;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class WorkspaceStorageModeController extends Controller
{
    public function availability(
        Request $request,
        WorkspaceStorageModeService $workspaceStorageModes,
    ): JsonResponse {
        $workspace = $this->currentWorkspace($request);

        $this->authorize('view', $workspace);

        return ApiResponse::success(
            data: [
                'availability' => $workspaceStorageModes->availability($workspace),
            ],
            message: 'Workspace storage mode availability retrieved.',
        );
    }

    public function onboardingState(
        Request $request,
        WorkspaceStorageModeService $workspaceStorageModes,
    ): JsonResponse {
        $workspace = $this->currentWorkspace($request);

        $this->authorize('view', $workspace);

        return ApiResponse::success(
            data: [
                'onboarding' => $workspaceStorageModes->managedStorageOnboardingState($workspace),
            ],
            message: 'Managed storage onboarding state retrieved.',
        );
    }

    public function updatePreference(
        UpdateWorkspaceStorageModePreferenceRequest $request,
        UpdateWorkspaceStorageModePreferenceAction $updateWorkspaceStorageModePreference,
        WorkspaceStorageModeService $workspaceStorageModes,
    ): JsonResponse {
        $workspace = $this->currentWorkspace($request);

        $this->authorize('updateStorageMode', $workspace);

        $workspace = $updateWorkspaceStorageModePreference(
            actor: $request->user(),
            workspace: $workspace,
            storageMode: StorageMode::from($request->validated('storage_mode')),
            request: $request,
        );

        return ApiResponse::success(
            data: [
                'current_workspace' => new WorkspaceContextResource([
                    'workspace' => $workspace,
                    'role' => $request->user()->roleForWorkspace($workspace)?->value,
                ]),
                'availability' => $workspaceStorageModes->availability($workspace),
                'onboarding' => $workspaceStorageModes->managedStorageOnboardingState($workspace),
            ],
            message: 'Workspace default storage mode updated.',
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
}
