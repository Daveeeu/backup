<?php

namespace App\Application\Agents\Actions;

use App\Application\Agents\Support\AgentSecretHasher;
use App\Application\Audit\AuditLogService;
use App\Application\Subscriptions\Services\WorkspaceLimitEnforcer;
use App\Domain\Agents\Enums\AgentStatus;
use App\Models\Agent;
use App\Models\AgentIdentity;
use App\Models\AgentRegistration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RegisterAgentAction
{
    public function __construct(
        private readonly AgentSecretHasher $secretHasher,
        private readonly AuditLogService $auditLogService,
        private readonly WorkspaceLimitEnforcer $workspaceLimitEnforcer,
    ) {}

    /**
     * @param  array{
     *     registration_token: string,
     *     name: string,
     *     hostname?: string|null,
     *     platform?: string|null,
     *     version?: string|null,
     *     fingerprint: string,
     *     key_algorithm: string,
     *     public_key: string,
     *     labels?: array<string, string>|null
     * }  $attributes
     * @return array{agent: Agent, identity: AgentIdentity, credential_secret: string}
     */
    public function __invoke(array $attributes, Request $request): array
    {
        return DB::transaction(function () use ($attributes, $request): array {
            [$registration] = $this->resolveRegistration($attributes['registration_token']);
            $this->workspaceLimitEnforcer->ensureAgentSlotAvailable($registration->workspace);

            if (Agent::query()->where('fingerprint', trim($attributes['fingerprint']))->exists()) {
                throw ValidationException::withMessages([
                    'fingerprint' => ['An agent with this identity already exists.'],
                ]);
            }

            $agent = Agent::query()->create([
                'public_id' => (string) Str::ulid(),
                'workspace_id' => $registration->workspace_id,
                'name' => trim($attributes['name']),
                'status' => AgentStatus::Pending,
                'fingerprint' => trim($attributes['fingerprint']),
                'hostname' => isset($attributes['hostname']) ? trim((string) $attributes['hostname']) : null,
                'platform' => isset($attributes['platform']) ? trim((string) $attributes['platform']) : null,
                'version' => isset($attributes['version']) ? trim((string) $attributes['version']) : null,
                'labels' => $attributes['labels'] ?? [],
                'metadata' => [],
                'registered_at' => now(),
            ]);

            $credentialSecret = Str::random(80);

            $identity = AgentIdentity::query()->create([
                'public_id' => (string) Str::ulid(),
                'agent_id' => $agent->getKey(),
                'key_algorithm' => trim($attributes['key_algorithm']),
                'public_key' => trim($attributes['public_key']),
                'fingerprint' => trim($attributes['fingerprint']),
                'credential_hash' => $this->secretHasher->make($credentialSecret),
                'issued_at' => now(),
                'metadata' => [
                    'registration_public_id' => $registration->public_id,
                ],
            ]);

            $registration->forceFill([
                'used_at' => now(),
                'used_by_agent_id' => $agent->getKey(),
                'last_used_ip' => $request->ip(),
            ])->save();

            $agent->load(['workspace', 'latestIdentity']);
            $registration->load('workspace');

            $this->auditLogService->record(
                event: 'agent.registered',
                actor: null,
                workspace: $registration->workspace,
                auditable: $agent,
                metadata: [
                    'agent_public_id' => $agent->public_id,
                    'registration_public_id' => $registration->public_id,
                    'fingerprint' => $agent->fingerprint,
                    'hostname' => $agent->hostname,
                ],
                request: $request,
            );

            return [
                'agent' => $agent,
                'identity' => $identity,
                'credential_secret' => $credentialSecret,
            ];
        });
    }

    /**
     * @return array{0: AgentRegistration, 1: string}
     */
    private function resolveRegistration(string $plainTextToken): array
    {
        if (! preg_match('/^agtreg_([A-Z0-9]{26})\.([A-Za-z0-9]+)$/', trim($plainTextToken), $matches)) {
            throw ValidationException::withMessages([
                'registration_token' => ['The registration token is invalid or expired.'],
            ]);
        }

        $registration = AgentRegistration::query()
            ->with('workspace')
            ->where('public_id', $matches[1])
            ->first();

        if (
            $registration === null
            || $registration->used_at !== null
            || $registration->expires_at->isPast()
            || ! $this->secretHasher->matches($matches[2], $registration->token_hash)
        ) {
            throw ValidationException::withMessages([
                'registration_token' => ['The registration token is invalid or expired.'],
            ]);
        }

        return [$registration, $matches[2]];
    }
}
