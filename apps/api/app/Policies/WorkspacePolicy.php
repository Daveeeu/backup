<?php

namespace App\Policies;

use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;

class WorkspacePolicy
{
    public function create(User $user): bool
    {
        return $user->exists;
    }

    public function view(User $user, Workspace $workspace): bool
    {
        return $user->hasAccessToWorkspace($workspace);
    }

    public function switch(User $user, Workspace $workspace): bool
    {
        return $this->view($user, $workspace);
    }

    public function listMembers(User $user, Workspace $workspace): bool
    {
        return $this->view($user, $workspace);
    }

    public function viewAgents(User $user, Workspace $workspace): bool
    {
        return $this->view($user, $workspace);
    }

    public function manageAgents(User $user, Workspace $workspace): bool
    {
        return $user->hasRoleAtLeast($workspace, WorkspaceRole::Admin);
    }

    public function update(User $user, Workspace $workspace): bool
    {
        return $user->hasRoleAtLeast($workspace, WorkspaceRole::Admin);
    }

    public function updateStorageMode(User $user, Workspace $workspace): bool
    {
        return $user->hasRoleAtLeast($workspace, WorkspaceRole::Operator);
    }
}
