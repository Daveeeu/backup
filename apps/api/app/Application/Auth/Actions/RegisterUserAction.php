<?php

namespace App\Application\Auth\Actions;

use App\Application\Audit\AuditLogService;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RegisterUserAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @param  array{name: string, email: string, password: string, device_name?: string}  $attributes
     */
    public function __invoke(array $attributes, Request $request): User
    {
        $user = DB::transaction(function () use ($attributes, $request): User {
            $user = User::query()->create([
                'name' => trim($attributes['name']),
                'email' => Str::lower(trim($attributes['email'])),
                'password' => $attributes['password'],
            ]);

            event(new Registered($user));

            $this->auditLogService->record(
                event: 'auth.registered',
                actor: $user,
                auditable: $user,
                metadata: [
                    'email' => $user->email,
                ],
                request: $request,
            );

            return $user;
        });

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return $user->fresh(['accessibleMemberships.workspace.currentSubscription.plan', 'currentWorkspace.currentSubscription.plan']);
    }
}
