<?php

namespace App\Application\Agents\Support;

class AgentSecretHasher
{
    public function make(string $secret): string
    {
        return hash('sha256', $secret);
    }

    public function matches(string $secret, string $expectedHash): bool
    {
        return hash_equals($expectedHash, $this->make($secret));
    }
}
