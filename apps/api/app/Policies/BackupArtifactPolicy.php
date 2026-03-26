<?php

namespace App\Policies;

use App\Models\BackupArtifact;
use App\Models\User;
use App\Models\Workspace;

class BackupArtifactPolicy
{
    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $user->hasAccessToWorkspace($workspace);
    }

    public function view(User $user, BackupArtifact $backupArtifact): bool
    {
        return $user->hasAccessToWorkspace($backupArtifact->workspace);
    }
}
