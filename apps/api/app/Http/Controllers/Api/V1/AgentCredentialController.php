<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Agents\Actions\AuthenticateAgentIdentityAction;
use App\Application\Agents\Actions\RecordAgentCheckInAction;
use App\Application\Agents\Actions\RotateAgentCredentialAction;
use App\Http\Controllers\Controller;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AgentCredentialController extends Controller
{
    public function rotate(
        Request $request,
        AuthenticateAgentIdentityAction $authenticateAgentIdentity,
        RecordAgentCheckInAction $recordAgentCheckIn,
        RotateAgentCredentialAction $rotateAgentCredential,
    ): JsonResponse {
        $authenticated = $authenticateAgentIdentity(
            agentPublicId: $request->header('X-Agent-Id'),
            credentialId: $request->header('X-Agent-Credential-Id'),
            credentialSecret: $request->bearerToken(),
            ipAddress: $request->ip(),
        );

        $recordAgentCheckIn(
            agent: $authenticated['agent'],
            identity: $authenticated['identity'],
            attributes: [],
        );

        $result = $rotateAgentCredential($authenticated['identity'], $request);

        return ApiResponse::success(
            data: [
                'credential' => [
                    'id' => $result['identity']->public_id,
                    'secret' => $result['credential_secret'],
                    'key_algorithm' => $result['identity']->key_algorithm,
                    'previous_credential_id' => $authenticated['identity']->public_id,
                ],
            ],
            message: 'Agent credential rotated successfully.',
        );
    }
}
