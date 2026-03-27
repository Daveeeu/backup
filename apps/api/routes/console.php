<?php

use App\Console\Commands\QueueExpiredBackupArtifactPurgesCommand;
use App\Jobs\DispatchScheduledBackupPoliciesJob;
use Illuminate\Support\Facades\Schedule;

Schedule::job(new DispatchScheduledBackupPoliciesJob)
    ->name('backups:dispatch-scheduled-policies')
    ->everyMinute();

Schedule::command(QueueExpiredBackupArtifactPurgesCommand::class)
    ->name('backup-artifacts:queue-expired-purges')
    ->everyFifteenMinutes();
