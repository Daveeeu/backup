<?php

namespace App\Application\Auth\Actions;

use App\Application\Audit\AuditLogService;
use App\Models\User;
use Illuminate\Http\Request;

class RefreshAuthenticatedSessionAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function __invoke(User $user, Request $request): User
    {
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        $this->auditLogService->record(
            event: 'auth.session_refreshed',
            actor: $user,
            workspace: $user->currentWorkspace,
            auditable: $user,
            request: $request,
        );

        return $user->fresh(['accessibleMemberships.workspace.currentSubscription.plan', 'currentWorkspace.currentSubscription.plan']);
    }
}
