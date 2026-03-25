<?php

namespace App\Policies;

use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Models\DatabaseConnection;
use App\Models\User;
use App\Models\Workspace;

class DatabaseConnectionPolicy
{
    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $user->hasAccessToWorkspace($workspace);
    }

    public function create(User $user, Workspace $workspace): bool
    {
        return $user->hasRoleAtLeast($workspace, WorkspaceRole::Operator);
    }

    public function view(User $user, DatabaseConnection $databaseConnection): bool
    {
        return $user->hasAccessToWorkspace($databaseConnection->workspace);
    }

    public function update(User $user, DatabaseConnection $databaseConnection): bool
    {
        return $user->hasRoleAtLeast($databaseConnection->workspace, WorkspaceRole::Operator);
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
