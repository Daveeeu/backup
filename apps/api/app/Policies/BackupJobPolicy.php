<?php

namespace App\Policies;

use App\Models\BackupJob;
use App\Models\User;
use App\Models\Workspace;
use App\Policies\Concerns\AuthorizesWorkspaceAccess;

class BackupJobPolicy
{
    use AuthorizesWorkspaceAccess;

    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $this->canViewWorkspace($user, $workspace);
    }

    public function view(User $user, BackupJob $backupJob): bool
    {
        return $this->canViewWorkspace($user, $backupJob->workspace);
    }
}
