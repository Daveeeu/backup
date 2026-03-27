<?php

namespace App\Application\Auth\Services;

use App\Application\Audit\AuditLogService;
use App\Domain\Auth\Enums\MachineTokenAbility;
use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WorkspaceApiTokenService
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @return Collection<int, PersonalAccessToken>
     */
    public function listForWorkspace(User $user, Workspace $workspace): Collection
    {
        return $user->tokens()
            ->where('workspace_id', $workspace->getKey())
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @return list<array{value:string,label:string,description:string,recommended:bool}>
     */
    public function availableScopeDefinitionsFor(User $user, Workspace $workspace): array
    {
        return array_map(
            static fn (MachineTokenAbility $ability): array => [
                'value' => $ability->value,
                'label' => $ability->label(),
                'description' => $ability->description(),
                'recommended' => $ability->recommended(),
            ],
            $this->availableAbilitiesFor($user, $workspace),
        );
    }

    /**
     * @param  array{name:string,abilities:list<string>,expires_in_days?:int|null}  $attributes
     * @return array{token:PersonalAccessToken,plain_text_token:string}
     */
    public function issueForWorkspace(
        User $user,
        Workspace $workspace,
        array $attributes,
        Request $request,
    ): array {
        $abilities = $this->normalizeRequestedAbilities($user, $workspace, $attributes['abilities'] ?? []);
        $expiresInDays = $this->normalizeExpiryDays($attributes['expires_in_days'] ?? null);

        return DB::transaction(function () use ($user, $workspace, $attributes, $abilities, $expiresInDays, $request): array {
            $newToken = $user->createToken(
                name: trim($attributes['name']),
                abilities: $abilities,
                expiresAt: now()->addDays($expiresInDays),
            );

            /** @var PersonalAccessToken $token */
            $token = $newToken->accessToken;
            $token->forceFill([
                'public_id' => $token->public_id ?: (string) Str::ulid(),
                'workspace_id' => $workspace->getKey(),
            ])->save();

            $token = $token->fresh();

            $this->auditLogService->record(
                event: 'auth.api_token_created',
                actor: $user,
                workspace: $workspace,
                auditable: $user,
                metadata: [
                    'token_public_id' => $token?->public_id,
                    'token_name' => $token?->name,
                    'abilities' => $abilities,
                    'expires_at' => $token?->expires_at?->toIso8601String(),
                ],
                request: $request,
            );

            return [
                'token' => $token,
                'plain_text_token' => $newToken->plainTextToken,
            ];
        });
    }

    public function revokeForWorkspace(
        User $user,
        Workspace $workspace,
        string $tokenPublicId,
        Request $request,
    ): void {
        /** @var PersonalAccessToken $token */
        $token = $user->tokens()
            ->where('workspace_id', $workspace->getKey())
            ->where('public_id', $tokenPublicId)
            ->firstOrFail();

        $this->auditLogService->record(
            event: 'auth.api_token_revoked',
            actor: $user,
            workspace: $workspace,
            auditable: $user,
            metadata: [
                'token_public_id' => $token->public_id,
                'token_name' => $token->name,
                'abilities' => $token->abilities ?? [],
                'last_used_at' => $token->last_used_at?->toIso8601String(),
            ],
            request: $request,
        );

        $token->delete();
    }

    /**
     * @return list<MachineTokenAbility>
     */
    private function availableAbilitiesFor(User $user, Workspace $workspace): array
    {
        $role = $user->roleForWorkspace($workspace);
        if ($role === null) {
            throw new AuthorizationException('The authenticated user no longer has access to this workspace.');
        }

        return array_values(array_filter(
            MachineTokenAbility::cases(),
            static fn (MachineTokenAbility $ability): bool => $role->weight() >= $ability->minimumWorkspaceRole()->weight(),
        ));
    }

    /**
     * @param  list<string>  $requestedAbilities
     * @return list<string>
     */
    private function normalizeRequestedAbilities(User $user, Workspace $workspace, array $requestedAbilities): array
    {
        $available = $this->availableAbilitiesFor($user, $workspace);
        $availableValues = array_map(static fn (MachineTokenAbility $ability): string => $ability->value, $available);
        $normalized = array_values(array_unique(array_filter(
            array_map(static fn (mixed $ability): string => is_string($ability) ? trim($ability) : '', $requestedAbilities),
            static fn (string $ability): bool => $ability !== '',
        )));

        if ($normalized === []) {
            throw new AuthorizationException('Select at least one API token scope before issuing a machine token.');
        }

        foreach ($normalized as $ability) {
            if (! in_array($ability, $availableValues, true)) {
                throw new AuthorizationException('The current workspace role cannot issue an API token with the requested scope set.');
            }
        }

        sort($normalized);

        return $normalized;
    }

    private function normalizeExpiryDays(?int $requestedDays): int
    {
        $default = max((int) config('api_tokens.default_expiration_days', 30), 1);
        $max = max((int) config('api_tokens.max_expiration_days', 90), $default);

        if ($requestedDays === null) {
            return $default;
        }

        return max(1, min($requestedDays, $max));
    }
}
