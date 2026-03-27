<?php

namespace App\Policies;

use App\Models\BackupArtifact;
use App\Models\User;
use App\Models\Workspace;
use App\Policies\Concerns\AuthorizesWorkspaceAccess;

class BackupArtifactPolicy
{
    use AuthorizesWorkspaceAccess;

    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $this->canViewWorkspace($user, $workspace);
    }

    public function view(User $user, BackupArtifact $backupArtifact): bool
    {
        return $this->canViewWorkspace($user, $backupArtifact->workspace);
    }
}
