<?php

namespace App\Policies;

use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Models\StorageTarget;
use App\Models\User;
use App\Models\Workspace;

class StorageTargetPolicy
{
    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $user->hasAccessToWorkspace($workspace);
    }

    public function create(User $user, Workspace $workspace): bool
    {
        return $user->hasRoleAtLeast($workspace, WorkspaceRole::Operator);
    }

    public function view(User $user, StorageTarget $storageTarget): bool
    {
        return $user->hasAccessToWorkspace($storageTarget->workspace);
    }

    public function update(User $user, StorageTarget $storageTarget): bool
    {
        return $user->hasRoleAtLeast($storageTarget->workspace, WorkspaceRole::Operator)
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
