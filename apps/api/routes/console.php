<?php

use App\Console\Commands\PruneExpiredManagedStorageArtifactsCommand;
use App\Jobs\DispatchScheduledBackupPoliciesJob;
use Illuminate\Support\Facades\Schedule;

Schedule::job(new DispatchScheduledBackupPoliciesJob)
    ->name('backups:dispatch-scheduled-policies')
    ->everyMinute();

Schedule::command(PruneExpiredManagedStorageArtifactsCommand::class)
    ->name('managed-storage:prune-expired')
    ->hourly();
