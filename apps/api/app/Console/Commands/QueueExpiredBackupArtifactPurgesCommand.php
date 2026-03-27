<?php

namespace App\Console\Commands;

use App\Application\Backups\Services\BackupArtifactPurgeService;
use Illuminate\Console\Command;

class QueueExpiredBackupArtifactPurgesCommand extends Command
{
    protected $signature = 'backup-artifacts:queue-expired-purges {--chunk=100 : Number of artifacts to inspect per chunk}';

    protected $description = 'Find expired backup artifacts and queue idempotent purge jobs.';

    public function handle(BackupArtifactPurgeService $backupArtifactPurgeService): int
    {
        $result = $backupArtifactPurgeService->queueExpiredArtifacts(
            chunk: (int) $this->option('chunk'),
        );

        $this->info(sprintf(
            'Expired artifact purge queueing finished. Queued: %d, Stale requeued: %d.',
            $result['queued'],
            $result['stale_requeued'],
        ));

        return self::SUCCESS;
    }
}
