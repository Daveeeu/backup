<?php

namespace App\Console\Commands;

use App\Application\Secrets\Services\LegacyJobSecretPayloadService;
use Illuminate\Console\Command;
use JsonException;

class SanitizeLegacyJobSecretPayloadsCommand extends Command
{
    protected $signature = 'backup-jobs:sanitize-legacy-secret-payloads
        {--chunk=250 : Number of backup jobs to inspect per chunk}
        {--json : Emit machine-readable JSON output}';

    protected $description = 'Migrate or scrub legacy plaintext execution secrets from backup job payloads.';

    public function handle(LegacyJobSecretPayloadService $legacyPayloads): int
    {
        $report = $legacyPayloads->sanitize(
            chunk: (int) $this->option('chunk'),
        );

        if ((bool) $this->option('json')) {
            try {
                $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
            } catch (JsonException) {
                $this->error('Failed to encode JSON sanitization report.');

                return self::FAILURE;
            }

            return self::SUCCESS;
        }

        $this->info(sprintf(
            'Legacy backup job payload sanitization finished. Scrubbed jobs: %d. Remaining affected jobs: %d.',
            $report['scrubbed_payloads'],
            $report['remaining_affected'],
        ));

        $this->table(
            ['Affected', 'Migrated', 'Reused Ref', 'Scrubbed', 'Terminal Scrub', 'Blocked', 'Remaining'],
            [[
                $report['affected'],
                $report['migrated_to_secret_reference'],
                $report['reused_existing_secret_reference'],
                $report['scrubbed_payloads'],
                $report['scrubbed_terminal_jobs'],
                $report['blocked'],
                $report['remaining_affected'],
            ]],
        );

        if ($report['jobs'] !== []) {
            $this->table(
                ['Job', 'Status', 'Action', 'Fields'],
                array_map(static fn (array $job): array => [
                    $job['public_id'],
                    $job['status'],
                    $job['action'],
                    implode(', ', $job['legacy_fields']),
                ], $report['jobs']),
            );
        }

        return self::SUCCESS;
    }
}
