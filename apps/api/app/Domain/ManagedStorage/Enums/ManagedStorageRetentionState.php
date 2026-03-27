<?php

namespace App\Domain\ManagedStorage\Enums;

enum ManagedStorageRetentionState: string
{
    case Healthy = 'healthy';
    case Expiring = 'expiring';
    case Expired = 'expired';
    case PurgeQueued = 'purge_queued';
    case PurgeFailed = 'purge_failed';
}
