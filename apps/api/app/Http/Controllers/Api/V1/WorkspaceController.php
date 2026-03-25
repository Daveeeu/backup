<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Workspaces\Actions\CreateWorkspaceAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Workspaces\CreateWorkspaceRequest;
use App\Http\Resources\Api\V1\WorkspaceContextResource;
use App\Models\Workspace;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;

class WorkspaceController extends Controller
{
    public function store(
        CreateWorkspaceRequest $request,
        CreateWorkspaceAction $createWorkspace,
    ): JsonResponse {
        $this->authorize('create', Workspace::class);

        $workspace = $createWorkspace($request->user(), $request->validated(), $request);

        return ApiResponse::success(
            data: [
                'workspace' => new WorkspaceContextResource([
                    'workspace' => $workspace,
                    'role' => 'owner',
                ]),
            ],
            message: 'Workspace created successfully.',
            status: 201,
        );
    }
}
