<?php

namespace App\Application\Agents\Actions;

use App\Application\Agents\Support\AgentSecretHasher;
use App\Domain\Agents\Enums\AgentStatus;
use App\Models\Agent;
use App\Models\AgentIdentity;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

class AuthenticateAgentIdentityAction
{
    public function __construct(
        private readonly AgentSecretHasher $secretHasher,
    ) {}

    /**
     * @return array{agent: Agent, identity: AgentIdentity}
     */
    public function __invoke(
        ?string $agentPublicId,
        ?string $credentialId,
        ?string $credentialSecret,
    ): array {
        if (
            $agentPublicId === null
            || trim($agentPublicId) === ''
            || $credentialId === null
            || trim($credentialId) === ''
            || $credentialSecret === null
            || trim($credentialSecret) === ''
        ) {
            throw new UnauthorizedHttpException('Bearer', 'Agent credentials are required.');
        }

        $agent = Agent::query()
            ->with(['workspace', 'latestIdentity'])
            ->where('public_id', trim($agentPublicId))
            ->first();

        if ($agent === null || $agent->effectiveStatus() === AgentStatus::Revoked) {
            throw new UnauthorizedHttpException('Bearer', 'The agent credentials are invalid.');
        }

        $identity = AgentIdentity::query()
            ->where('public_id', trim($credentialId))
            ->where('agent_id', $agent->getKey())
            ->first();

        if (
            $identity === null
            || $identity->revoked_at !== null
            || ($identity->expires_at !== null && $identity->expires_at->isPast())
            || ! $this->secretHasher->matches(trim($credentialSecret), $identity->credential_hash)
        ) {
            throw new UnauthorizedHttpException('Bearer', 'The agent credentials are invalid.');
        }

        return [
            'agent' => $agent,
            'identity' => $identity,
        ];
    }
}
