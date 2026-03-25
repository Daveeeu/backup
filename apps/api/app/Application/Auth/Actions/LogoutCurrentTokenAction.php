<?php

namespace App\Application\Auth\Actions;

use App\Application\Audit\AuditLogService;
use App\Models\User;
use Illuminate\Http\Request;

class LogoutCurrentTokenAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function __invoke(User $user, Request $request): void
    {
        $currentToken = $user->currentAccessToken();

        if ($currentToken !== null && method_exists($currentToken, 'delete')) {
            $currentToken->delete();
        }

        $this->auditLogService->record(
            event: 'auth.logged_out',
            actor: $user,
            workspace: $user->currentWorkspace,
            auditable: $user,
            request: $request,
        );
    }
}
