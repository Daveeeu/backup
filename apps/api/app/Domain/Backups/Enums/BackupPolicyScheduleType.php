<?php

namespace App\Domain\Backups\Enums;

enum BackupPolicyScheduleType: string
{
    case Manual = 'manual';
    case Cron = 'cron';
}
