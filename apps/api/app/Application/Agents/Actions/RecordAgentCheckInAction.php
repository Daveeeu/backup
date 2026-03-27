<?php

namespace App\Application\Agents\Actions;

use App\Domain\Agents\Enums\AgentStatus;
use App\Models\Agent;
use App\Models\AgentIdentity;
use Illuminate\Support\Facades\DB;

class RecordAgentCheckInAction
{
    public function __construct(
        private readonly FinalizeAgentCredentialRotationAction $finalizeAgentCredentialRotation,
    ) {}

    /**
     * @param  array{
     *     hostname?: string|null,
     *     platform?: string|null,
     *     version?: string|null,
     *     labels?: array<string, string>|null
     * }  $attributes
     */
    public function __invoke(
        Agent $agent,
        AgentIdentity $identity,
        array $attributes,
    ): Agent {
        return DB::transaction(function () use ($agent, $identity, $attributes): Agent {
            $identity->loadMissing('rotatedFrom');

            ($this->finalizeAgentCredentialRotation)($identity);

            $now = now();

            $agent->forceFill([
                'status' => AgentStatus::Active,
                'hostname' => isset($attributes['hostname']) ? trim((string) $attributes['hostname']) : $agent->hostname,
                'platform' => isset($attributes['platform']) ? trim((string) $attributes['platform']) : $agent->platform,
                'version' => isset($attributes['version']) ? trim((string) $attributes['version']) : $agent->version,
                'labels' => $attributes['labels'] ?? ($agent->labels ?? []),
                'last_seen_at' => $now,
            ])->save();

            $identity->forceFill([
                'last_used_at' => $now,
            ])->save();

            return $agent->fresh()->load(['workspace', 'latestIdentity']);
        });
    }
}
