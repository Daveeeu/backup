<?php

namespace App\Console\Commands;

use App\Application\Audit\AuditLogService;
use App\Application\StorageTargets\Support\PlatformManagedStorageService;
use App\Domain\StorageTargets\Enums\StorageTargetSource;
use App\Models\BackupArtifact;
use Illuminate\Console\Command;
use Throwable;

class PruneExpiredManagedStorageArtifactsCommand extends Command
{
    protected $signature = 'managed-storage:prune-expired';

    protected $description = 'Delete expired platform-managed backup artifacts based on workspace retention windows.';

    public function handle(
        PlatformManagedStorageService $platformManagedStorage,
        AuditLogService $auditLogService,
    ): int {
        $deleted = 0;
        $failed = 0;

        BackupArtifact::query()
            ->with('workspace')
            ->where('storage_source', StorageTargetSource::PlatformManaged->value)
            ->whereNotNull('retention_expires_at')
            ->where('retention_expires_at', '<=', now())
            ->orderBy('id')
            ->chunkById(100, function ($artifacts) use ($platformManagedStorage, $auditLogService, &$deleted, &$failed): void {
                foreach ($artifacts as $artifact) {
                    try {
                        $platformManagedStorage->deleteArtifactObject($artifact);
                        $artifact->forceFill([
                            'deletion_reason' => 'retention_expired',
                        ])->save();
                        $artifact->delete();

                        $auditLogService->record(
                            event: 'backup_artifact.retention_pruned',
                            workspace: $artifact->workspace,
                            auditable: $artifact,
                            metadata: [
                                'artifact_public_id' => $artifact->public_id,
                                'storage_path' => $artifact->storage_path,
                                'retention_expires_at' => $artifact->retention_expires_at?->toIso8601String(),
                            ],
                        );

                        $deleted++;
                    } catch (Throwable $throwable) {
                        report($throwable);
                        $failed++;
                    }
                }
            });

        $this->info(sprintf('Managed storage prune completed. Deleted: %d, Failed: %d.', $deleted, $failed));

        return self::SUCCESS;
    }
}
