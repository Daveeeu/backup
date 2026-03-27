<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Auth\Services\WorkspaceApiTokenService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\StoreWorkspaceApiTokenRequest;
use App\Http\Resources\Api\V1\WorkspaceApiTokenResource;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WorkspaceApiTokenController extends Controller
{
    public function index(Request $request, WorkspaceApiTokenService $workspaceApiTokens): JsonResponse
    {
        $workspace = $this->currentWorkspace($request);
        $user = $request->user();

        return ApiResponse::success(
            data: [
                'tokens' => WorkspaceApiTokenResource::collection(
                    $workspaceApiTokens->listForWorkspace($user, $workspace)
                ),
                'available_scopes' => $workspaceApiTokens->availableScopeDefinitionsFor($user, $workspace),
            ],
            message: 'Workspace API tokens retrieved.',
        );
    }

    public function store(
        StoreWorkspaceApiTokenRequest $request,
        WorkspaceApiTokenService $workspaceApiTokens,
    ): JsonResponse {
        $workspace = $this->currentWorkspace($request);
        $result = $workspaceApiTokens->issueForWorkspace(
            $request->user(),
            $workspace,
            $request->validated(),
            $request,
        );

        return ApiResponse::success(
            data: [
                'token' => new WorkspaceApiTokenResource($result['token']),
                'plain_text_token' => $result['plain_text_token'],
                'available_scopes' => $workspaceApiTokens->availableScopeDefinitionsFor($request->user(), $workspace),
            ],
            message: 'Workspace API token created.',
            status: 201,
        );
    }

    public function destroy(
        Request $request,
        string $tokenPublicId,
        WorkspaceApiTokenService $workspaceApiTokens,
    ): JsonResponse {
        $workspace = $this->currentWorkspace($request);

        $workspaceApiTokens->revokeForWorkspace(
            $request->user(),
            $workspace,
            $tokenPublicId,
            $request,
        );

        return ApiResponse::success(
            message: 'Workspace API token revoked.',
        );
    }
}
