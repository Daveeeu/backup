<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Agents\Actions\RegisterAgentAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Agents\AgentRegisterRequest;
use App\Http\Resources\Api\V1\AgentResource;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;

class AgentProvisioningController extends Controller
{
    public function store(
        AgentRegisterRequest $request,
        RegisterAgentAction $registerAgent,
    ): JsonResponse {
        $result = $registerAgent($request->validated(), $request);

        return ApiResponse::success(
            data: [
                'agent' => new AgentResource($result['agent']),
                'credential' => [
                    'id' => $result['identity']->public_id,
                    'secret' => $result['credential_secret'],
                    'key_algorithm' => $result['identity']->key_algorithm,
                ],
            ],
            message: 'Agent registered successfully.',
            status: 201,
        );
    }
}
