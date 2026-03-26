<?php

namespace App\Application\Backups\Actions;

use App\Domain\Backups\Enums\BackupPolicyScheduleType;
use App\Models\BackupPolicy;
use Cron\CronExpression;
use Throwable;

class EnqueueScheduledBackupPoliciesAction
{
    public function __construct(
        private readonly CreateBackupJobAction $createBackupJob,
    ) {}

    public function __invoke(): void
    {
        $now = now();

        BackupPolicy::query()
            ->with(['agent', 'databaseConnection', 'storageTarget', 'workspace'])
            ->where('is_active', true)
            ->where('schedule_type', BackupPolicyScheduleType::Cron)
            ->orderBy('id')
            ->each(function (BackupPolicy $policy) use ($now): void {
                if ($policy->cron_expression === null) {
                    return;
                }

                if (! CronExpression::factory($policy->cron_expression)->isDue($now)) {
                    return;
                }

                if (
                    $policy->last_dispatched_at !== null
                    && $policy->last_dispatched_at->copy()->startOfMinute()->equalTo($now->copy()->startOfMinute())
                ) {
                    return;
                }

                try {
                    $this->createBackupJob->scheduled($policy);
                } catch (Throwable $throwable) {
                    report($throwable);
                }
            });
    }
}
