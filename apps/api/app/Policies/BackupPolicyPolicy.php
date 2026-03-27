<?php

namespace App\Policies;

use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Models\BackupPolicy;
use App\Models\User;
use App\Models\Workspace;
use App\Policies\Concerns\AuthorizesWorkspaceAccess;

class BackupPolicyPolicy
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

    public function view(User $user, BackupPolicy $backupPolicy): bool
    {
        return $this->canViewWorkspace($user, $backupPolicy->workspace);
    }

    public function update(User $user, BackupPolicy $backupPolicy): bool
    {
        return $this->canManageWorkspace($user, $backupPolicy->workspace, WorkspaceRole::Operator);
    }

    public function delete(User $user, BackupPolicy $backupPolicy): bool
    {
        return $this->update($user, $backupPolicy);
    }

    public function run(User $user, BackupPolicy $backupPolicy): bool
    {
        return $this->update($user, $backupPolicy);
    }
}
