<?php

namespace App\Application\Agents\Actions;

use App\Models\Agent;

class ResolveAgentStatusAction
{
    public function __invoke(Agent $agent): Agent
    {
        $effectiveStatus = $agent->effectiveStatus();

        if ($agent->status !== $effectiveStatus) {
            $agent->forceFill([
                'status' => $effectiveStatus,
            ])->save();
        }

        return $agent->fresh()->load(['workspace', 'latestIdentity']);
    }
}
