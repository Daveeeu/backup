<?php

namespace App\Policies;

use App\Models\BackupJob;
use App\Models\User;
use App\Models\Workspace;

class BackupJobPolicy
{
    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $user->hasAccessToWorkspace($workspace);
    }

    public function view(User $user, BackupJob $backupJob): bool
    {
        return $user->hasAccessToWorkspace($backupJob->workspace);
    }
}
