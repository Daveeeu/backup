<?php

namespace App\Policies;

use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Models\RestoreJob;
use App\Models\User;
use App\Models\Workspace;

class RestoreJobPolicy
{
    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $user->hasAccessToWorkspace($workspace);
    }

    public function create(User $user, Workspace $workspace): bool
    {
        return $user->hasRoleAtLeast($workspace, WorkspaceRole::Operator);
    }

    public function view(User $user, RestoreJob $restoreJob): bool
    {
        return $user->hasAccessToWorkspace($restoreJob->workspace);
    }

    public function approve(User $user, RestoreJob $restoreJob): bool
    {
        return $user->hasRoleAtLeast($restoreJob->workspace, WorkspaceRole::Admin);
    }

    public function reject(User $user, RestoreJob $restoreJob): bool
    {
        return $this->approve($user, $restoreJob);
    }
}
