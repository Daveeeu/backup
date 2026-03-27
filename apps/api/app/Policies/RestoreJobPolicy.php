<?php

namespace App\Policies;

use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Models\RestoreJob;
use App\Models\User;
use App\Models\Workspace;
use App\Policies\Concerns\AuthorizesWorkspaceAccess;

class RestoreJobPolicy
{
    use AuthorizesWorkspaceAccess;

    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $this->canViewWorkspace($user, $workspace);
    }

    public function create(User $user, Workspace $workspace): bool
    {
        return $this->canManageWorkspace($user, $workspace, WorkspaceRole::Operator);
    }

    public function view(User $user, RestoreJob $restoreJob): bool
    {
        return $this->canViewWorkspace($user, $restoreJob->workspace);
    }

    public function approve(User $user, RestoreJob $restoreJob): bool
    {
        return $this->canManageWorkspace($user, $restoreJob->workspace, WorkspaceRole::Admin);
    }

    public function reject(User $user, RestoreJob $restoreJob): bool
    {
        return $this->approve($user, $restoreJob);
    }
}
