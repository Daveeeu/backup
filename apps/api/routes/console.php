<?php

use App\Jobs\DispatchScheduledBackupPoliciesJob;
use Illuminate\Support\Facades\Schedule;

Schedule::job(new DispatchScheduledBackupPoliciesJob())
    ->name('backups:dispatch-scheduled-policies')
    ->everyMinute();
