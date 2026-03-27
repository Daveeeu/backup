<?php

namespace App\Application\Agents\Actions;

use App\Application\Audit\AuditLogService;
use App\Models\AgentIdentity;
use Illuminate\Http\Request;

class RevokeAgentCredentialAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function __invoke(
        AgentIdentity $identity,
        string $reason,
        ?Request $request = null,
        ?AgentIdentity $replacement = null,
    ): AgentIdentity {
        if ($identity->revoked_at !== null) {
            return $identity;
        }

        $identity->forceFill([
            'revoked_at' => now(),
            'revocation_reason' => $reason,
        ])->save();

        $agent = $identity->agent()->with('workspace')->first();

        if ($agent !== null) {
            $this->auditLogService->record(
                event: 'agent.credential.revoked',
                actor: $request?->user(),
                workspace: $agent->workspace,
                auditable: $agent,
                metadata: [
                    'agent_public_id' => $agent->public_id,
                    'credential_id' => $identity->public_id,
                    'reason' => $reason,
                    'replacement_credential_id' => $replacement?->public_id,
                    'trigger' => $request?->user() !== null ? 'operator' : 'agent',
                ],
                request: $request,
            );
        }

        return $identity;
    }
}
