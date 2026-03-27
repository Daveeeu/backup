<?php

namespace App\Application\Auth\Actions;

use App\Application\Audit\AuditLogService;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class LogoutCurrentTokenAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function __invoke(User $user, Request $request): void
    {
        if ($request->boolean('all_devices') && config('session.driver') === 'database') {
            DB::table((string) config('session.table', 'sessions'))
                ->where('user_id', $user->getKey())
                ->delete();

            $user->tokens()->delete();
        }

        $currentToken = $user->currentAccessToken();

        if ($currentToken !== null && method_exists($currentToken, 'delete')) {
            $currentToken->delete();
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $this->auditLogService->record(
            event: 'auth.logged_out',
            actor: $user,
            workspace: $user->currentWorkspace,
            auditable: $user,
            metadata: [
                'all_devices' => $request->boolean('all_devices'),
            ],
            request: $request,
        );
    }
}
