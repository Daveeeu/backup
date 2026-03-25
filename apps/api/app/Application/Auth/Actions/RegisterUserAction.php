<?php

namespace App\Application\Auth\Actions;

use App\Application\Audit\AuditLogService;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RegisterUserAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @param  array{name: string, email: string, password: string, device_name?: string}  $attributes
     * @return array{token: string, user: User}
     */
    public function __invoke(array $attributes, Request $request): array
    {
        return DB::transaction(function () use ($attributes, $request): array {
            $user = User::query()->create([
                'name' => trim($attributes['name']),
                'email' => Str::lower(trim($attributes['email'])),
                'password' => $attributes['password'],
            ]);

            event(new Registered($user));

            $token = $user->createToken($attributes['device_name'] ?? $this->resolveDeviceName($request))->plainTextToken;

            $this->auditLogService->record(
                event: 'auth.registered',
                actor: $user,
                auditable: $user,
                metadata: [
                    'email' => $user->email,
                ],
                request: $request,
            );

            return [
                'token' => $token,
                'user' => $user,
            ];
        });
    }

    private function resolveDeviceName(Request $request): string
    {
        return (string) str($request->userAgent() ?? 'api-client')->limit(100, '');
    }
}
