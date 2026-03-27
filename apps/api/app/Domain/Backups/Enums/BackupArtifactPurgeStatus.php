<?php

namespace App\Domain\Backups\Enums;

enum BackupArtifactPurgeStatus: string
{
    case Active = 'active';
    case Queued = 'queued';
    case Purged = 'purged';
    case Failed = 'failed';
}
