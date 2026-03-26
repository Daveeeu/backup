<?php

namespace App\Domain\Restores\Enums;

enum RestoreJobStatus: string
{
    case Requested = 'requested';
    case Approved = 'approved';
    case Running = 'running';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Rejected = 'rejected';
}
