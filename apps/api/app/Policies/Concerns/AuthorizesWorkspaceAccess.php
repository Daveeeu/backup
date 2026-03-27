<?php

namespace App\Policies\Concerns;

use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;

trait AuthorizesWorkspaceAccess
{
    protected function canViewWorkspace(User $user, Workspace $workspace): bool
    {
        return $user->hasAccessToWorkspace($workspace);
    }

    protected function canManageWorkspace(User $user, Workspace $workspace, WorkspaceRole $minimumRole): bool
    {
        return $user->hasRoleAtLeast($workspace, $minimumRole);
    }
}
