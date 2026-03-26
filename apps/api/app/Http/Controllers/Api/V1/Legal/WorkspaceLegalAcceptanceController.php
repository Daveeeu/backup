<?php

namespace App\Http\Controllers\Api\V1\Legal;

use App\Application\Legal\Actions\RecordWorkspaceLegalAcceptancesAction;
use App\Application\Legal\Services\WorkspaceLegalDocumentService;
use App\Domain\Subscriptions\Enums\PlanFeatureKey;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Legal\ListWorkspaceLegalDocumentsRequest;
use App\Http\Requests\Api\V1\Legal\StoreWorkspaceLegalAcceptanceRequest;
use App\Http\Resources\Api\V1\StorageTargetResource;
use App\Models\Workspace;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class WorkspaceLegalAcceptanceController extends Controller
{
    public function index(
        ListWorkspaceLegalDocumentsRequest $request,
        WorkspaceLegalDocumentService $workspaceLegalDocuments,
    ): JsonResponse {
        $workspace = $this->currentWorkspace($request);

        $this->authorize('view', $workspace);

        $feature = PlanFeatureKey::from($request->validated('feature_key'));

        return ApiResponse::success(
            data: [
                'status' => $workspaceLegalDocuments->acceptanceStatus(
                    $workspace,
                    $feature,
                    includeBodies: false,
                ),
            ],
            message: 'Workspace legal acceptance status retrieved.',
        );
    }

    public function store(
        StoreWorkspaceLegalAcceptanceRequest $request,
        RecordWorkspaceLegalAcceptancesAction $recordWorkspaceLegalAcceptances,
    ): JsonResponse {
        $workspace = $this->currentWorkspace($request);

        $this->authorize('update', $workspace);

        $result = $recordWorkspaceLegalAcceptances(
            actor: $request->user(),
            workspace: $workspace,
            feature: PlanFeatureKey::from($request->validated('feature_key')),
            acceptedDocumentVersionIds: $request->validated('accepted_document_version_ids'),
            request: $request,
        );

        return ApiResponse::success(
            data: [
                'status' => $result['legal_status'],
                'summary' => $result['summary'],
                'storage_target' => $result['storage_target'] === null
                    ? null
                    : new StorageTargetResource($result['storage_target']),
            ],
            message: 'Workspace legal acceptance recorded.',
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
