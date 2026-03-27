<?php

namespace App\Application\Agents\Actions;

use App\Application\Agents\Exceptions\AgentCredentialManagementException;
use App\Application\Agents\Services\AgentCredentialManagementService;
use App\Application\Audit\AuditLogService;
use App\Models\Agent;
use App\Models\AgentIdentity;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RotateManagedAgentCredentialAction
{
    public function __construct(
        private readonly AgentCredentialManagementService $credentialManagement,
        private readonly IssueAgentCredentialAction $issueAgentCredential,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @return array{identity: AgentIdentity, credential_secret: string}
     */
    public function __invoke(Agent $agent, User $actor, Request $request): array
    {
        return DB::transaction(function () use ($agent, $actor, $request): array {
            /** @var Agent $agent */
            $agent = Agent::query()
                ->with('workspace')
                ->findOrFail($agent->getKey());

            $sourceIdentity = $this->credentialManagement->latestCredentialSource($agent);

            if ($sourceIdentity === null) {
                throw AgentCredentialManagementException::missingRotationSource();
            }

            [
                'identity' => $newIdentity,
                'credential_secret' => $credentialSecret,
            ] = ($this->issueAgentCredential)(
                agent: $agent,
                keyAlgorithm: $sourceIdentity->key_algorithm,
                publicKey: $sourceIdentity->public_key,
                fingerprint: $sourceIdentity->fingerprint,
                metadata: array_merge($sourceIdentity->metadata ?? [], [
                    'issued_via' => 'operator_rotation',
                    'issued_by_user_id' => $actor->getKey(),
                    'rotated_from_credential_id' => $sourceIdentity->public_id,
                ]),
                rotatedFrom: $sourceIdentity,
            );

            $this->auditLogService->record(
                event: 'agent.credential.rotated',
                actor: $actor,
                workspace: $agent->workspace,
                auditable: $agent,
                metadata: [
                    'agent_public_id' => $agent->public_id,
                    'previous_credential_id' => $sourceIdentity->public_id,
                    'credential_id' => $newIdentity->public_id,
                    'trigger' => 'operator',
                ],
                request: $request,
            );

            return [
                'identity' => $newIdentity,
                'credential_secret' => $credentialSecret,
            ];
        });
    }
}
