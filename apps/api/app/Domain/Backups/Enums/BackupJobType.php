<?php

namespace App\Domain\Backups\Enums;

enum BackupJobType: string
{
    case BackupDatabase = 'backup_database';
    case TestConnection = 'test_connection';
    case VerifyBackup = 'verify_backup';
    case RestoreDatabase = 'restore_database';
}
