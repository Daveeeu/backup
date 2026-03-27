<?php

namespace App\Domain\Auth\Enums;

use App\Domain\Workspaces\Enums\WorkspaceRole;

enum MachineTokenAbility: string
{
    case WorkspaceRead = 'workspace.read';
    case WorkspaceWrite = 'workspace.write';

    public function label(): string
    {
        return match ($this) {
            self::WorkspaceRead => 'Workspace read',
            self::WorkspaceWrite => 'Workspace write',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::WorkspaceRead => 'Read workspace-scoped backup, restore, storage, agent and subscription state.',
            self::WorkspaceWrite => 'Create or update workspace-scoped operational resources such as backup policies, restore jobs and connection definitions.',
        };
    }

    public function minimumWorkspaceRole(): WorkspaceRole
    {
        return match ($this) {
            self::WorkspaceRead => WorkspaceRole::Viewer,
            self::WorkspaceWrite => WorkspaceRole::Operator,
        };
    }

    public function recommended(): bool
    {
        return match ($this) {
            self::WorkspaceRead => true,
            self::WorkspaceWrite => false,
        };
    }
}
