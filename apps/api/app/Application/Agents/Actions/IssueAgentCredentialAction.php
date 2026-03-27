<?php

namespace App\Application\Agents\Actions;

use App\Application\Agents\Services\AgentCredentialManagementService;
use App\Application\Agents\Support\AgentSecretHasher;
use App\Models\Agent;
use App\Models\AgentIdentity;
use Illuminate\Support\Str;

class IssueAgentCredentialAction
{
    public function __construct(
        private readonly AgentSecretHasher $secretHasher,
        private readonly AgentCredentialManagementService $credentialManagement,
    ) {}

    /**
     * @return array{identity: AgentIdentity, credential_secret: string}
     */
    public function __invoke(
        Agent $agent,
        string $keyAlgorithm,
        string $publicKey,
        string $fingerprint,
        array $metadata = [],
        ?AgentIdentity $rotatedFrom = null,
    ): array {
        $this->credentialManagement->ensureActiveCredentialSlotAvailable($agent);

        $credentialSecret = Str::random(80);

        $identity = AgentIdentity::query()->create([
            'public_id' => (string) Str::ulid(),
            'agent_id' => $agent->getKey(),
            'key_algorithm' => trim($keyAlgorithm),
            'public_key' => trim($publicKey),
            'fingerprint' => trim($fingerprint),
            'credential_hash' => $this->secretHasher->make($credentialSecret),
            'rotated_from_identity_id' => $rotatedFrom?->getKey(),
            'issued_at' => now(),
            'metadata' => $metadata,
        ]);

        return [
            'identity' => $identity,
            'credential_secret' => $credentialSecret,
        ];
    }
}
