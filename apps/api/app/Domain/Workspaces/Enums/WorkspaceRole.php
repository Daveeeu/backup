<?php

namespace App\Domain\Workspaces\Enums;

enum WorkspaceRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Operator = 'operator';
    case Viewer = 'viewer';

    public function weight(): int
    {
        return match ($this) {
            self::Viewer => 10,
            self::Operator => 20,
            self::Admin => 30,
            self::Owner => 40,
        };
    }

    public function canManageWorkspace(): bool
    {
        return in_array($this, [self::Owner, self::Admin], true);
    }

    public function canManageMembers(): bool
    {
        return in_array($this, [self::Owner, self::Admin], true);
    }
}
