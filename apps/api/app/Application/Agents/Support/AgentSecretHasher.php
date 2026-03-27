<?php

namespace App\Application\Agents\Support;

use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Support\Facades\Hash;

class AgentSecretHasher
{
    public function make(string $secret): string
    {
        return $this->driver()->make($secret);
    }

    public function matches(string $secret, string $expectedHash): bool
    {
        if ($this->isLegacySha256Hash($expectedHash)) {
            return hash_equals($expectedHash, hash('sha256', $secret));
        }

        return $this->driver()->check($secret, $expectedHash);
    }

    public function needsRehash(string $hash): bool
    {
        if ($this->isLegacySha256Hash($hash)) {
            return true;
        }

        return $this->driver()->needsRehash($hash);
    }

    public function algorithm(string $hash): string
    {
        if ($this->isLegacySha256Hash($hash)) {
            return 'legacy_sha256';
        }

        $info = $this->driver()->info($hash);

        return strtolower((string) ($info['algoName'] ?? $info['algo'] ?? 'unknown'));
    }

    private function driver(): Hasher
    {
        return Hash::driver((string) config('agents.secret_hash_driver', 'argon2id'));
    }

    private function isLegacySha256Hash(string $hash): bool
    {
        return (bool) preg_match('/\A[a-f0-9]{64}\z/i', trim($hash));
    }
}
