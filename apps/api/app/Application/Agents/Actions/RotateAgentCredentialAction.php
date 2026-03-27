<?php

namespace App\Application\Agents\Actions;

use App\Application\Agents\Exceptions\AgentCredentialException;
use App\Application\Audit\AuditLogService;
use App\Models\AgentIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RotateAgentCredentialAction
{
    public function __construct(
        private readonly IssueAgentCredentialAction $issueAgentCredential,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @return array{identity: AgentIdentity, credential_secret: string}
     */
    public function __invoke(AgentIdentity $currentIdentity, Request $request): array
    {
        return DB::transaction(function () use ($currentIdentity, $request): array {
            /** @var AgentIdentity|null $currentIdentity */
            $currentIdentity = AgentIdentity::query()
                ->with(['agent.workspace'])
                ->find($currentIdentity->getKey());

            if ($currentIdentity === null || ! $currentIdentity->isActive()) {
                throw AgentCredentialException::invalid();
            }

            $agent = $currentIdentity->agent;

            $result = ($this->issueAgentCredential)(
                agent: $agent,
                keyAlgorithm: $currentIdentity->key_algorithm,
                publicKey: $currentIdentity->public_key,
                fingerprint: $currentIdentity->fingerprint,
                metadata: array_merge($currentIdentity->metadata ?? [], [
                    'issued_via' => 'agent_rotation',
                    'rotated_from_credential_id' => $currentIdentity->public_id,
                ]),
                rotatedFrom: $currentIdentity,
            );

            $newIdentity = $result['identity'];

            $this->auditLogService->record(
                event: 'agent.credential.rotated',
                actor: $request->user(),
                workspace: $agent->workspace,
                auditable: $agent,
                metadata: [
                    'agent_public_id' => $agent->public_id,
                    'previous_credential_id' => $currentIdentity->public_id,
                    'credential_id' => $newIdentity->public_id,
                    'trigger' => $request->user() !== null ? 'operator' : 'agent',
                ],
                request: $request,
            );

            return $result;
        });
    }
}
