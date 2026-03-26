<?php

namespace App\Application\Agents\Actions;

use App\Application\Agents\Support\AgentSecretHasher;
use App\Application\Audit\AuditLogService;
use App\Application\Subscriptions\Services\WorkspaceLimitEnforcer;
use App\Models\AgentRegistration;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GenerateAgentRegistrationTokenAction
{
    public function __construct(
        private readonly AgentSecretHasher $secretHasher,
        private readonly AuditLogService $auditLogService,
        private readonly WorkspaceLimitEnforcer $workspaceLimitEnforcer,
    ) {}

    /**
     * @param  array{name: string, expires_in_minutes?: int}  $attributes
     * @return array{registration: AgentRegistration, plain_text_token: string}
     */
    public function __invoke(
        User $actor,
        Workspace $workspace,
        array $attributes,
        Request $request,
    ): array {
        return DB::transaction(function () use ($actor, $workspace, $attributes, $request): array {
            $this->workspaceLimitEnforcer->ensureAgentSlotAvailable($workspace);

            $publicId = (string) Str::ulid();
            $secret = Str::random(64);
            $expiresAt = now()->addMinutes(
                (int) ($attributes['expires_in_minutes'] ?? config('agents.registration_token_ttl_minutes', 60))
            );

            $registration = AgentRegistration::query()->create([
                'public_id' => $publicId,
                'workspace_id' => $workspace->getKey(),
                'created_by' => $actor->getKey(),
                'name' => trim($attributes['name']),
                'token_hash' => $this->secretHasher->make($secret),
                'expires_at' => $expiresAt,
                'metadata' => [],
            ]);

            $this->auditLogService->record(
                event: 'agent.registration_token.created',
                actor: $actor,
                workspace: $workspace,
                auditable: $registration,
                metadata: [
                    'registration_public_id' => $registration->public_id,
                    'name' => $registration->name,
                    'expires_at' => $expiresAt->toIso8601String(),
                ],
                request: $request,
            );

            return [
                'registration' => $registration,
                'plain_text_token' => sprintf('agtreg_%s.%s', $publicId, $secret),
            ];
        });
    }
}
