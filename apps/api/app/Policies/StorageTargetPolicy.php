<?php

namespace App\Policies;

use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Models\StorageTarget;
use App\Models\User;
use App\Models\Workspace;
use App\Policies\Concerns\AuthorizesWorkspaceAccess;

class StorageTargetPolicy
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

    public function view(User $user, StorageTarget $storageTarget): bool
    {
        return $this->canViewWorkspace($user, $storageTarget->workspace);
    }

    public function update(User $user, StorageTarget $storageTarget): bool
    {
        return $this->canManageWorkspace($user, $storageTarget->workspace, WorkspaceRole::Operator)
            && $storageTarget->isUserProvided();
    }

    public function delete(User $user, StorageTarget $storageTarget): bool
    {
        return $this->update($user, $storageTarget);
    }

    public function testConnection(User $user, StorageTarget $storageTarget): bool
    {
        return $this->update($user, $storageTarget);
    }
}
