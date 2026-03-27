<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Agents\Actions\RevokeAgentCredentialAction;
use App\Application\Agents\Actions\RotateManagedAgentCredentialAction;
use App\Application\Agents\Services\AgentCredentialManagementService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Agents\RevokeAgentCredentialRequest;
use App\Http\Resources\Api\V1\AgentCredentialResource;
use App\Http\Resources\Api\V1\AgentResource;
use App\Models\Agent;
use App\Models\AgentIdentity;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WorkspaceAgentCredentialController extends Controller
{
    public function index(
        Request $request,
        string $agentPublicId,
        AgentCredentialManagementService $credentialManagement,
    ): JsonResponse {
        $workspace = $this->currentWorkspace($request);

        $this->authorize('viewAgentCredentials', $workspace);

        $agent = $this->resolveAgent($agentPublicId);
        $credentials = $credentialManagement->listForAgent($agent);

        return ApiResponse::success(
            data: [
                'agent' => new AgentResource($agent->loadMissing(['workspace', 'latestIdentity'])),
                'credentials' => AgentCredentialResource::collection($credentials),
                'policy' => $credentialManagement->summaryForAgent($agent, $credentials),
            ],
            message: 'Agent credentials retrieved.',
        );
    }

    public function rotate(
        Request $request,
        string $agentPublicId,
        RotateManagedAgentCredentialAction $rotateManagedAgentCredential,
        AgentCredentialManagementService $credentialManagement,
    ): JsonResponse {
        $workspace = $this->currentWorkspace($request);

        $this->authorize('manageAgentCredentials', $workspace);

        $agent = $this->resolveAgent($agentPublicId);
        $result = $rotateManagedAgentCredential($agent, $request->user(), $request);
        $credentials = $credentialManagement->listForAgent($agent);

        return ApiResponse::success(
            data: [
                'agent' => new AgentResource($agent->loadMissing(['workspace', 'latestIdentity'])),
                'credential' => new AgentCredentialResource($result['identity']->loadMissing(['rotatedFrom', 'rotatedTo'])),
                'plain_text_secret' => $result['credential_secret'],
                'policy' => $credentialManagement->summaryForAgent($agent, $credentials),
            ],
            message: 'Replacement agent credential issued.',
            status: 201,
        );
    }

    public function revoke(
        RevokeAgentCredentialRequest $request,
        string $agentPublicId,
        string $credentialPublicId,
        RevokeAgentCredentialAction $revokeAgentCredential,
        AgentCredentialManagementService $credentialManagement,
    ): JsonResponse {
        $workspace = $this->currentWorkspace($request);

        $this->authorize('manageAgentCredentials', $workspace);

        $agent = $this->resolveAgent($agentPublicId);
        /** @var AgentIdentity $identity */
        $identity = $agent->identities()
            ->with(['rotatedFrom', 'rotatedTo'])
            ->where('public_id', $credentialPublicId)
            ->firstOrFail();

        $identity = $revokeAgentCredential(
            identity: $identity,
            reason: trim((string) $request->validated('reason')),
            request: $request,
        )->loadMissing(['rotatedFrom', 'rotatedTo']);

        $credentials = $credentialManagement->listForAgent($agent);

        return ApiResponse::success(
            data: [
                'agent' => new AgentResource($agent->loadMissing(['workspace', 'latestIdentity'])),
                'credential' => new AgentCredentialResource($identity),
                'policy' => $credentialManagement->summaryForAgent($agent, $credentials),
            ],
            message: 'Agent credential revoked.',
        );
    }

    private function resolveAgent(string $agentPublicId): Agent
    {
        return Agent::query()
            ->with(['workspace', 'latestIdentity'])
            ->where('public_id', $agentPublicId)
            ->firstOrFail();
    }
}
