<?php

namespace App\Console\Commands;

use App\Application\Secrets\Services\JobSecretReferenceService;
use Illuminate\Console\Command;

class PruneExpiredJobSecretReferencesCommand extends Command
{
    protected $signature = 'backup-jobs:prune-secret-references {--chunk=250 : Number of secret references to inspect per chunk}';

    protected $description = 'Prune released or expired backup job secret references.';

    public function handle(JobSecretReferenceService $jobSecretReferences): int
    {
        $deleted = $jobSecretReferences->pruneExpired(
            chunk: (int) $this->option('chunk'),
        );

        $this->info(sprintf(
            'Backup job secret reference prune finished. Deleted: %d.',
            $deleted,
        ));

        return self::SUCCESS;
    }
}
