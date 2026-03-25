<?php

namespace App\Domain\Backups\Enums;

enum BackupJobStatus: string
{
    case Pending = 'pending';
    case Dispatched = 'dispatched';
    case Running = 'running';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
}
