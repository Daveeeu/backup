<?php

namespace App\Application\Agents\Actions;

use App\Models\AgentIdentity;

class FinalizeAgentCredentialRotationAction
{
    public function __construct(
        private readonly RevokeAgentCredentialAction $revokeAgentCredential,
    ) {}

    public function __invoke(AgentIdentity $identity): void
    {
        if ($identity->rotated_from_identity_id === null) {
            return;
        }

        $previousIdentity = $identity->rotatedFrom;

        if ($previousIdentity === null || $previousIdentity->agent_id !== $identity->agent_id) {
            return;
        }

        ($this->revokeAgentCredential)(
            identity: $previousIdentity,
            reason: 'rotated',
            replacement: $identity,
        );
    }
}
