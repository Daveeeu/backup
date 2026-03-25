<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Workspaces\Queries\ListWorkspaceMembersQuery;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\WorkspaceMemberResource;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class WorkspaceMemberController extends Controller
{
    public function index(Request $request, ListWorkspaceMembersQuery $listWorkspaceMembers): JsonResponse
    {
        $user = $request->user()->load('currentWorkspace');
        $workspace = $user->currentWorkspace;

        if ($workspace === null) {
            throw new HttpException(409, 'No active workspace selected.');
        }

        $this->authorize('listMembers', $workspace);

        return ApiResponse::success(
            data: [
                'members' => WorkspaceMemberResource::collection($listWorkspaceMembers($workspace)),
            ],
            message: 'Workspace members retrieved.',
        );
    }
}
