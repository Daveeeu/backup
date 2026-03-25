<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Agents\Actions\GenerateAgentRegistrationTokenAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Agents\GenerateAgentRegistrationRequest;
use App\Http\Resources\Api\V1\AgentRegistrationResource;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

class WorkspaceAgentRegistrationController extends Controller
{
    public function store(
        GenerateAgentRegistrationRequest $request,
        GenerateAgentRegistrationTokenAction $generateAgentRegistrationToken,
    ): JsonResponse {
        $user = $request->user()->load('currentWorkspace');
        $workspace = $user->currentWorkspace;

        if ($workspace === null) {
            throw new HttpException(409, 'No active workspace selected.');
        }

        $this->authorize('manageAgents', $workspace);

        $result = $generateAgentRegistrationToken(
            actor: $user,
            workspace: $workspace,
            attributes: $request->validated(),
            request: $request,
        );

        return ApiResponse::success(
            data: [
                'registration' => new AgentRegistrationResource($result['registration']),
                'plain_text_token' => $result['plain_text_token'],
            ],
            message: 'Agent registration token generated.',
            status: 201,
        );
    }
}
