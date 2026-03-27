<?php

namespace App\Jobs;

use App\Application\Backups\Services\BackupArtifactPurgeService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PurgeBackupArtifactJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly int $artifactId,
        public readonly string $reason = 'retention_expired',
        public readonly string $trigger = 'automatic',
    ) {}

    public function handle(BackupArtifactPurgeService $backupArtifactPurgeService): void
    {
        $backupArtifactPurgeService->executePurge(
            artifactId: $this->artifactId,
            reason: $this->reason,
            trigger: $this->trigger,
        );
    }
}
