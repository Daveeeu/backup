<?php

namespace App\Application\Agents\Support;

use App\Application\Agents\Exceptions\AgentCredentialException;
use Illuminate\Support\Facades\RateLimiter;

class AgentCredentialRateLimiter
{
    public function ensureNotRateLimited(string $agentPublicId, string $credentialId, string $ipAddress): void
    {
        $key = $this->key($agentPublicId, $credentialId, $ipAddress);
        $maxAttempts = max((int) config('agents.auth_failure_max_attempts', 6), 1);

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            throw AgentCredentialException::rateLimited(RateLimiter::availableIn($key));
        }
    }

    public function hit(string $agentPublicId, string $credentialId, string $ipAddress): void
    {
        RateLimiter::hit(
            $this->key($agentPublicId, $credentialId, $ipAddress),
            max((int) config('agents.auth_failure_decay_seconds', 300), 60),
        );
    }

    public function clear(string $agentPublicId, string $credentialId, string $ipAddress): void
    {
        RateLimiter::clear($this->key($agentPublicId, $credentialId, $ipAddress));
    }

    private function key(string $agentPublicId, string $credentialId, string $ipAddress): string
    {
        return implode('|', [
            'agent-credential-auth',
            trim($agentPublicId),
            trim($credentialId),
            trim($ipAddress) !== '' ? trim($ipAddress) : 'unknown-ip',
        ]);
    }
}
