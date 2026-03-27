<?php

namespace Tests\Unit\Application\Agents;

use App\Application\Agents\Support\AgentSecretHasher;
use Tests\TestCase;

class AgentSecretHasherTest extends TestCase
{
    public function test_it_uses_framework_hashing_for_new_secrets(): void
    {
        $hasher = app(AgentSecretHasher::class);
        $hash = $hasher->make('agent-secret-value');

        $this->assertNotSame(hash('sha256', 'agent-secret-value'), $hash);
        $this->assertTrue($hasher->matches('agent-secret-value', $hash));
        $this->assertFalse($hasher->needsRehash($hash));
    }

    public function test_it_remains_backward_compatible_with_legacy_sha256_hashes(): void
    {
        $hasher = app(AgentSecretHasher::class);
        $legacyHash = hash('sha256', 'legacy-secret');

        $this->assertTrue($hasher->matches('legacy-secret', $legacyHash));
        $this->assertTrue($hasher->needsRehash($legacyHash));
        $this->assertSame('legacy_sha256', $hasher->algorithm($legacyHash));
    }
}
