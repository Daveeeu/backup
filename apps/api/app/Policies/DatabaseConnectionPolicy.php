<?php

namespace App\Policies;

use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Models\DatabaseConnection;
use App\Models\User;
use App\Models\Workspace;
use App\Policies\Concerns\AuthorizesWorkspaceAccess;

class DatabaseConnectionPolicy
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

    public function view(User $user, DatabaseConnection $databaseConnection): bool
    {
        return $this->canViewWorkspace($user, $databaseConnection->workspace);
    }

    public function update(User $user, DatabaseConnection $databaseConnection): bool
    {
        return $this->canManageWorkspace($user, $databaseConnection->workspace, WorkspaceRole::Operator);
    }

    public function delete(User $user, DatabaseConnection $databaseConnection): bool
    {
        return $this->update($user, $databaseConnection);
    }

    public function testConnection(User $user, DatabaseConnection $databaseConnection): bool
    {
        return $this->update($user, $databaseConnection);
    }
}
