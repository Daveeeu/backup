<?php

namespace App\Console\Commands;

use App\Application\Secrets\Services\LegacyJobSecretPayloadService;
use Illuminate\Console\Command;
use JsonException;

class AuditLegacyJobSecretPayloadsCommand extends Command
{
    protected $signature = 'backup-jobs:audit-legacy-secret-payloads
        {--chunk=250 : Number of backup jobs to inspect per chunk}
        {--json : Emit machine-readable JSON output}';

    protected $description = 'Audit backup jobs that still contain legacy plaintext execution secrets in their payload.';

    public function handle(LegacyJobSecretPayloadService $legacyPayloads): int
    {
        $report = $legacyPayloads->audit(
            chunk: (int) $this->option('chunk'),
        );

        if ((bool) $this->option('json')) {
            try {
                $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
            } catch (JsonException) {
                $this->error('Failed to encode JSON audit report.');

                return self::FAILURE;
            }

            return self::SUCCESS;
        }

        $this->info(sprintf(
            'Legacy backup job payload audit finished. Affected jobs: %d.',
            $report['affected'],
        ));

        $this->table(
            ['Scanned', 'Affected', 'Sanitizable', 'Blocked', 'Active', 'Terminal'],
            [[
                $report['scanned'],
                $report['affected'],
                $report['sanitizable'],
                $report['blocked'],
                $report['active'],
                $report['terminal'],
            ]],
        );

        if ($report['jobs'] !== []) {
            $this->table(
                ['Job', 'Status', 'Agent', 'Has Ref', 'Sanitizable', 'Blocked', 'Fields'],
                array_map(static fn (array $job): array => [
                    $job['public_id'],
                    $job['status'],
                    $job['agent_id'] ?? '-',
                    $job['has_secret_reference'] ? 'yes' : 'no',
                    $job['sanitizable'] ? 'yes' : 'no',
                    $job['blocked'] ? 'yes' : 'no',
                    implode(', ', $job['legacy_fields']),
                ], $report['jobs']),
            );
        }

        return self::SUCCESS;
    }
}
