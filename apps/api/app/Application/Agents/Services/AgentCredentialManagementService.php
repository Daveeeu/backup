<?php

namespace App\Application\Agents\Services;

use App\Application\Agents\Exceptions\AgentCredentialManagementException;
use App\Models\Agent;
use App\Models\AgentIdentity;
use Illuminate\Database\Eloquent\Collection;

class AgentCredentialManagementService
{
    public function maxActiveCredentials(): int
    {
        return max((int) config('agents.max_active_credentials', 2), 1);
    }

    /**
     * @return Collection<int, AgentIdentity>
     */
    public function listForAgent(Agent $agent): Collection
    {
        return $agent->identities()
            ->with(['rotatedFrom', 'rotatedTo'])
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->get();
    }

    public function latestCredentialSource(Agent $agent): ?AgentIdentity
    {
        return $agent->identities()
            ->with(['rotatedFrom', 'rotatedTo'])
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->first();
    }

    public function activeCredentialCount(Agent $agent): int
    {
        return $agent->activeIdentities()->count();
    }

    public function ensureActiveCredentialSlotAvailable(Agent $agent): void
    {
        $activeCount = $this->activeCredentialCount($agent);
        $limit = $this->maxActiveCredentials();

        if ($activeCount >= $limit) {
            throw AgentCredentialManagementException::activeCredentialLimitReached($limit, $activeCount);
        }
    }

    /**
     * @param  Collection<int, AgentIdentity>|null  $credentials
     * @return array{
     *     max_active_credentials:int,
     *     active_credential_count:int,
     *     can_issue_replacement:bool,
     *     pending_cutover:bool,
     *     latest_issued_credential_id:?string
     * }
     */
    public function summaryForAgent(Agent $agent, ?Collection $credentials = null): array
    {
        $credentials ??= $this->listForAgent($agent);
        $activeCount = $credentials
            ->filter(static fn (AgentIdentity $identity): bool => $identity->isActive())
            ->count();
        $limit = $this->maxActiveCredentials();
        $latest = $credentials->first();

        return [
            'max_active_credentials' => $limit,
            'active_credential_count' => $activeCount,
            'can_issue_replacement' => $activeCount < $limit,
            'pending_cutover' => $credentials->contains(
                static fn (AgentIdentity $identity): bool => $identity->status()->value === 'superseded'
                    && $identity->isActive(),
            ),
            'latest_issued_credential_id' => $latest?->public_id,
        ];
    }
}
