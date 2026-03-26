<?php

namespace App\Http\Controllers\Api\V1\StorageTargets;

use App\Application\StorageTargets\Actions\AcceptManagedStorageTermsAction;
use App\Application\Subscriptions\Services\WorkspaceSubscriptionSummaryService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorageTargets\AcceptManagedStorageTermsRequest;
use App\Http\Resources\Api\V1\StorageTargetResource;
use App\Models\Workspace;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ManagedStorageConsentController extends Controller
{
    public function store(
        AcceptManagedStorageTermsRequest $request,
        AcceptManagedStorageTermsAction $acceptManagedStorageTerms,
        WorkspaceSubscriptionSummaryService $workspaceSubscriptionSummary,
    ): JsonResponse {
        $workspace = $this->currentWorkspace($request);

        $this->authorize('update', $workspace);

        $result = $acceptManagedStorageTerms(
            actor: $request->user(),
            workspace: $workspace,
            termsVersion: $request->validated('terms_version'),
            request: $request,
        );

        return ApiResponse::success(
            data: [
                'storage_target' => new StorageTargetResource($result['storage_target']),
                'summary' => $workspaceSubscriptionSummary($workspace->fresh()),
            ],
            message: 'Managed storage terms accepted for the current workspace.',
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
