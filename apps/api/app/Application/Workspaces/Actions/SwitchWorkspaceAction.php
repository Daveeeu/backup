<?php

namespace App\Application\Workspaces\Actions;

use App\Application\Audit\AuditLogService;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\Request;

class SwitchWorkspaceAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function __invoke(User $user, Workspace $workspace, Request $request): Workspace
    {
        $user->forceFill([
            'current_workspace_id' => $workspace->getKey(),
        ])->save();

        $this->auditLogService->record(
            event: 'workspace.switched',
            actor: $user,
            workspace: $workspace,
            auditable: $workspace,
            metadata: [
                'role' => $user->roleForWorkspace($workspace)?->value,
            ],
            request: $request,
        );

        return $workspace->load('currentSubscription.plan');
    }
}
