<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Agents\Actions\AuthenticateAgentIdentityAction;
use App\Application\Agents\Actions\RecordAgentCheckInAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Agents\AgentCheckInRequest;
use App\Http\Resources\Api\V1\AgentResource;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;

class AgentHeartbeatController extends Controller
{
    public function store(
        AgentCheckInRequest $request,
        AuthenticateAgentIdentityAction $authenticateAgentIdentity,
        RecordAgentCheckInAction $recordAgentCheckIn,
    ): JsonResponse {
        $authenticated = $authenticateAgentIdentity(
            agentPublicId: $request->header('X-Agent-Id'),
            credentialId: $request->header('X-Agent-Credential-Id'),
            credentialSecret: $request->bearerToken(),
            ipAddress: $request->ip(),
        );

        $agent = $recordAgentCheckIn(
            agent: $authenticated['agent'],
            identity: $authenticated['identity'],
            attributes: $request->validated(),
        );

        return ApiResponse::success(
            data: [
                'agent' => new AgentResource($agent),
                'checked_in_at' => $agent->last_seen_at?->toIso8601String(),
                'credential' => [
                    'id' => $authenticated['identity']->public_id,
                    'rotation_recommended' => $authenticated['rotation_recommended'],
                    'rotation_reason' => $authenticated['rotation_reason'],
                ],
            ],
            message: 'Agent check-in accepted.',
        );
    }
}
