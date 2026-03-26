<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\StorageAccounting\Services\StorageAccountingService;
use App\Application\Subscriptions\Services\WorkspaceEntitlementService;
use App\Application\Subscriptions\Services\WorkspaceSubscriptionSummaryService;
use App\Application\Workspaces\Actions\SwitchWorkspaceAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Workspaces\SwitchCurrentWorkspaceRequest;
use App\Http\Resources\Api\V1\WorkspaceContextResource;
use App\Models\Workspace;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CurrentWorkspaceController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user()->load([
            'currentWorkspace.currentSubscription.plan',
            'memberships',
        ]);

        $workspace = $user->currentWorkspace;
        $role = $workspace !== null ? $user->roleForWorkspace($workspace)?->value : null;

        return ApiResponse::success(
            data: [
                'current_workspace' => $workspace !== null
                    ? new WorkspaceContextResource([
                        'workspace' => $workspace,
                        'role' => $role,
                    ])
                    : null,
            ],
            message: $workspace !== null
                ? 'Current workspace retrieved.'
                : 'No active workspace selected.',
        );
    }

    public function update(
        SwitchCurrentWorkspaceRequest $request,
        SwitchWorkspaceAction $switchWorkspace,
    ): JsonResponse {
        /** @var Workspace $workspace */
        $workspace = Workspace::query()->findOrFail($request->validated('workspace_id'));

        $this->authorize('switch', $workspace);

        $user = $request->user();
        $workspace = $switchWorkspace($user, $workspace, $request);

        return ApiResponse::success(
            data: [
                'current_workspace' => new WorkspaceContextResource([
                    'workspace' => $workspace,
                    'role' => $user->roleForWorkspace($workspace)?->value,
                ]),
            ],
            message: 'Workspace context updated.',
        );
    }

    public function subscriptionSummary(
        Request $request,
        WorkspaceSubscriptionSummaryService $workspaceSubscriptionSummary,
    ): JsonResponse {
        $user = $request->user()->load('currentWorkspace.currentSubscription.plan');
        $workspace = $user->currentWorkspace;

        return ApiResponse::success(
            data: [
                'summary' => $workspace !== null
                    ? $workspaceSubscriptionSummary($workspace)
                    : null,
            ],
            message: $workspace !== null
                ? 'Workspace subscription summary retrieved.'
                : 'No active workspace selected.',
        );
    }

    public function storageUsageSummary(
        Request $request,
        WorkspaceEntitlementService $entitlements,
        StorageAccountingService $storageAccounting,
    ): JsonResponse {
        $user = $request->user()->load('currentWorkspace.currentSubscription.plan');
        $workspace = $user->currentWorkspace;

        return ApiResponse::success(
            data: [
                'summary' => $workspace !== null
                    ? $storageAccounting->workspaceSummary(
                        $workspace,
                        $entitlements->managedStorageQuotaBytes($workspace),
                    )
                    : null,
            ],
            message: $workspace !== null
                ? 'Workspace storage usage summary retrieved.'
                : 'No active workspace selected.',
        );
    }
}
