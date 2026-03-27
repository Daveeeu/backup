<?php

namespace App\Policies;

use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Policies\Concerns\AuthorizesWorkspaceAccess;

class WorkspacePolicy
{
    use AuthorizesWorkspaceAccess;

    public function create(User $user): bool
    {
        return $user->exists;
    }

    public function view(User $user, Workspace $workspace): bool
    {
        return $this->canViewWorkspace($user, $workspace);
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

    public function viewAgentCredentials(User $user, Workspace $workspace): bool
    {
        return $this->canManageWorkspace($user, $workspace, WorkspaceRole::Operator);
    }

    public function manageAgentCredentials(User $user, Workspace $workspace): bool
    {
        return $this->canManageWorkspace($user, $workspace, WorkspaceRole::Operator);
    }

    public function manageAgents(User $user, Workspace $workspace): bool
    {
        return $this->canManageWorkspace($user, $workspace, WorkspaceRole::Admin);
    }

    public function update(User $user, Workspace $workspace): bool
    {
        return $this->canManageWorkspace($user, $workspace, WorkspaceRole::Admin);
    }

    public function updateStorageMode(User $user, Workspace $workspace): bool
    {
        return $this->canManageWorkspace($user, $workspace, WorkspaceRole::Operator);
    }
}
