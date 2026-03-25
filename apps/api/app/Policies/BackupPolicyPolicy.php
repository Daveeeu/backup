<?php

namespace App\Policies;

use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Models\BackupPolicy;
use App\Models\User;
use App\Models\Workspace;

class BackupPolicyPolicy
{
    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $user->hasAccessToWorkspace($workspace);
    }

    public function create(User $user, Workspace $workspace): bool
    {
        return $user->hasRoleAtLeast($workspace, WorkspaceRole::Operator);
    }

    public function view(User $user, BackupPolicy $backupPolicy): bool
    {
        return $user->hasAccessToWorkspace($backupPolicy->workspace);
    }

    public function update(User $user, BackupPolicy $backupPolicy): bool
    {
        return $user->hasRoleAtLeast($backupPolicy->workspace, WorkspaceRole::Operator);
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
