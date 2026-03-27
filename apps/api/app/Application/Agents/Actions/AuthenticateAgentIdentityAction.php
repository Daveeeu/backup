<?php

namespace App\Application\Agents\Actions;

use App\Application\Agents\Exceptions\AgentCredentialException;
use App\Application\Agents\Support\AgentCredentialRateLimiter;
use App\Application\Agents\Support\AgentSecretHasher;
use App\Domain\Agents\Enums\AgentStatus;
use App\Models\Agent;
use App\Models\AgentIdentity;

class AuthenticateAgentIdentityAction
{
    public function __construct(
        private readonly AgentSecretHasher $secretHasher,
        private readonly AgentCredentialRateLimiter $rateLimiter,
    ) {}

    /**
     * @return array{agent: Agent, identity: AgentIdentity, rotation_recommended: bool, rotation_reason: ?string}
     */
    public function __invoke(
        ?string $agentPublicId,
        ?string $credentialId,
        ?string $credentialSecret,
        ?string $ipAddress = null,
    ): array {
        $agentPublicId = trim((string) $agentPublicId);
        $credentialId = trim((string) $credentialId);
        $credentialSecret = trim((string) $credentialSecret);
        $ipAddress = trim((string) $ipAddress);

        if (
            $agentPublicId === ''
            || $credentialId === ''
            || $credentialSecret === ''
        ) {
            throw AgentCredentialException::missing();
        }

        $this->rateLimiter->ensureNotRateLimited($agentPublicId, $credentialId, $ipAddress);

        $agent = Agent::query()
            ->with(['workspace', 'latestIdentity'])
            ->where('public_id', $agentPublicId)
            ->first();

        if ($agent === null || $agent->effectiveStatus() === AgentStatus::Revoked) {
            $this->rateLimiter->hit($agentPublicId, $credentialId, $ipAddress);

            throw AgentCredentialException::invalid();
        }

        $identity = AgentIdentity::query()
            ->with('rotatedFrom')
            ->where('public_id', $credentialId)
            ->where('agent_id', $agent->getKey())
            ->first();

        if ($identity === null) {
            $this->rateLimiter->hit($agentPublicId, $credentialId, $ipAddress);

            throw AgentCredentialException::invalid();
        }

        if ($identity->revoked_at !== null) {
            throw AgentCredentialException::revoked($identity->revocation_reason ?? 'revoked');
        }

        if ($identity->expires_at !== null && $identity->expires_at->isPast()) {
            throw AgentCredentialException::expired();
        }

        if (! $this->secretHasher->matches($credentialSecret, $identity->credential_hash)) {
            $this->rateLimiter->hit($agentPublicId, $credentialId, $ipAddress);

            throw AgentCredentialException::invalid();
        }

        $this->rateLimiter->clear($agentPublicId, $credentialId, $ipAddress);

        $rotationRecommended = (bool) config('agents.rotate_credentials_on_rehash', true)
            && $this->secretHasher->needsRehash($identity->credential_hash);

        return [
            'agent' => $agent,
            'identity' => $identity,
            'rotation_recommended' => $rotationRecommended,
            'rotation_reason' => $rotationRecommended
                ? ($this->secretHasher->algorithm($identity->credential_hash) === 'legacy_sha256'
                    ? 'legacy_hash'
                    : 'hash_rehash_required')
                : null,
        ];
    }
}
