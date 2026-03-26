<?php

namespace App\Observers;

use App\Application\StorageAccounting\Services\StorageAccountingService;
use App\Domain\StorageAccounting\Enums\StorageUsageEventType;
use App\Models\BackupArtifact;

class BackupArtifactObserver
{
    /**
     * @var array<int, array<string, int|string|null>>
     */
    private static array $previousStates = [];

    public function __construct(
        private readonly StorageAccountingService $storageAccounting,
    ) {}

    public function updating(BackupArtifact $artifact): void
    {
        if (! $artifact->isDirty(['size_bytes', 'storage_mode', 'workspace_id'])) {
            return;
        }

        $this->rememberPreviousState($artifact);
    }

    public function created(BackupArtifact $artifact): void
    {
        $this->storageAccounting->recordArtifactMutation(
            artifact: $artifact,
            previousState: null,
            eventType: StorageUsageEventType::ArtifactRegistered,
        );
    }

    public function updated(BackupArtifact $artifact): void
    {
        if (! $artifact->wasChanged(['size_bytes', 'storage_mode', 'workspace_id'])) {
            return;
        }

        $this->storageAccounting->recordArtifactMutation(
            artifact: $artifact,
            previousState: $this->pullPreviousState($artifact),
            eventType: StorageUsageEventType::ArtifactUpdated,
        );
    }

    public function deleting(BackupArtifact $artifact): void
    {
        $this->rememberPreviousState($artifact);
    }

    public function deleted(BackupArtifact $artifact): void
    {
        if (! $artifact->trashed()) {
            return;
        }

        $this->storageAccounting->recordArtifactMutation(
            artifact: $artifact,
            previousState: $this->pullPreviousState($artifact),
            eventType: StorageUsageEventType::ArtifactDeleted,
            metadata: [
                'deletion_reason' => $artifact->deletion_reason,
            ],
        );
    }

    public function restoring(BackupArtifact $artifact): void
    {
        $this->rememberPreviousState($artifact);
    }

    public function restored(BackupArtifact $artifact): void
    {
        $this->storageAccounting->recordArtifactMutation(
            artifact: $artifact,
            previousState: $this->pullPreviousState($artifact),
            eventType: StorageUsageEventType::ArtifactRestored,
        );
    }

    private function rememberPreviousState(BackupArtifact $artifact): void
    {
        self::$previousStates[spl_object_id($artifact)] = $this->storageAccounting->snapshotOriginalArtifact($artifact);
    }

    /**
     * @return array<string, int|string|null>|null
     */
    private function pullPreviousState(BackupArtifact $artifact): ?array
    {
        $key = spl_object_id($artifact);
        $state = self::$previousStates[$key] ?? null;

        unset(self::$previousStates[$key]);

        return $state;
    }
}
