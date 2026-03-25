<?php

namespace App\Application\Auth\Actions;

use App\Application\Audit\AuditLogService;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthenticateUserAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @param  array{email: string, password: string, device_name?: string}  $credentials
     * @return array{token: string, user: User}
     */
    public function __invoke(array $credentials, Request $request): array
    {
        $email = Str::lower(trim($credentials['email']));

        /** @var User|null $user */
        $user = User::query()
            ->with(['memberships.workspace.currentSubscription.plan', 'currentWorkspace.currentSubscription.plan'])
            ->where('email', $email)
            ->first();

        if ($user === null || ! Hash::check($credentials['password'], $user->password)) {
            throw new AuthenticationException('The provided credentials are invalid.');
        }

        if ($user->current_workspace_id === null) {
            $user->current_workspace_id = $user->memberships->first()?->workspace_id;
        }

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        $token = $user->createToken($credentials['device_name'] ?? $this->resolveDeviceName($request))->plainTextToken;

        $this->auditLogService->record(
            event: 'auth.logged_in',
            actor: $user,
            workspace: $user->currentWorkspace,
            auditable: $user,
            metadata: [
                'email_verified' => $user->hasVerifiedEmail(),
            ],
            request: $request,
        );

        return [
            'token' => $token,
            'user' => $user->fresh(['memberships.workspace.currentSubscription.plan', 'currentWorkspace.currentSubscription.plan']),
        ];
    }

    private function resolveDeviceName(Request $request): string
    {
        return (string) str($request->userAgent() ?? 'api-client')->limit(100, '');
    }
}
