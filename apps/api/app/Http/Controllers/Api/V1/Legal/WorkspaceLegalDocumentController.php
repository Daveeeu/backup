<?php

namespace App\Http\Controllers\Api\V1\Legal;

use App\Application\Legal\Services\WorkspaceLegalDocumentService;
use App\Domain\Subscriptions\Enums\PlanFeatureKey;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Legal\ListWorkspaceLegalDocumentsRequest;
use App\Http\Requests\Api\V1\Legal\ShowWorkspaceLegalDocumentRequest;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;

class WorkspaceLegalDocumentController extends Controller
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
            message: 'Required workspace legal documents retrieved.',
        );
    }

    public function show(
        ShowWorkspaceLegalDocumentRequest $request,
        string $documentCode,
        WorkspaceLegalDocumentService $workspaceLegalDocuments,
    ): JsonResponse {
        $workspace = $this->currentWorkspace($request);

        $this->authorize('view', $workspace);

        return ApiResponse::success(
            data: [
                'document' => $workspaceLegalDocuments->documentDetails(
                    $workspace,
                    $documentCode,
                    $request->validated('version'),
                ),
            ],
            message: 'Legal document retrieved.',
        );
    }
}
