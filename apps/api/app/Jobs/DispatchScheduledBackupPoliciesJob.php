<?php

namespace App\Jobs;

use App\Application\Backups\Actions\EnqueueScheduledBackupPoliciesAction;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DispatchScheduledBackupPoliciesJob implements ShouldQueue
{
    use Queueable;

    public function handle(EnqueueScheduledBackupPoliciesAction $enqueueScheduledBackupPolicies): void
    {
        $enqueueScheduledBackupPolicies();
    }
}
