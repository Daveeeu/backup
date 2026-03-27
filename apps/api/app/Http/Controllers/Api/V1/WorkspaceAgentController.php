<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Agents\Actions\ResolveAgentStatusAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\AgentResource;
use App\Models\Agent;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WorkspaceAgentController extends Controller
{
    public function index(
        Request $request,
        ResolveAgentStatusAction $resolveAgentStatus,
    ): JsonResponse {
        $workspace = $this->currentWorkspace($request);

        $this->authorize('viewAgents', $workspace);

        $agents = Agent::query()
            ->with(['workspace', 'latestIdentity'])
            ->latest()
            ->get()
            ->map(fn (Agent $agent) => $resolveAgentStatus($agent));

        return ApiResponse::success(
            data: [
                'agents' => AgentResource::collection($agents),
            ],
            message: 'Agents retrieved.',
        );
    }

    public function show(
        Request $request,
        string $agentPublicId,
        ResolveAgentStatusAction $resolveAgentStatus,
    ): JsonResponse {
        $workspace = $this->currentWorkspace($request);

        $this->authorize('viewAgents', $workspace);

        /** @var Agent $agent */
        $agent = Agent::query()
            ->with(['workspace', 'latestIdentity'])
            ->where('public_id', $agentPublicId)
            ->firstOrFail();

        $agent = $resolveAgentStatus($agent);

        return ApiResponse::success(
            data: [
                'agent' => new AgentResource($agent),
            ],
            message: 'Agent status retrieved.',
        );
    }
}
