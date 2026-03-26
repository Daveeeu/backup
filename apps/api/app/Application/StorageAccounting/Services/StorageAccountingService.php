<?php

namespace App\Application\StorageAccounting\Services;

use App\Application\Audit\AuditLogService;
use App\Domain\StorageAccounting\Enums\StorageMode;
use App\Domain\StorageAccounting\Enums\StorageUsageEventType;
use App\Models\BackupArtifact;
use App\Models\StorageUsageEvent;
use App\Models\Workspace;
use App\Models\WorkspaceStorageUsage;
use Illuminate\Support\Facades\DB;

class StorageAccountingService
{
    /**
     * @param  array<string, mixed>|null  $previousState
     */
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @return array<string, int|string|null>|null
     */
    public function snapshotArtifact(?BackupArtifact $artifact): ?array
    {
        if ($artifact === null || ! $artifact->exists) {
            return null;
        }

        $storageMode = $artifact->storage_mode instanceof StorageMode
            ? $artifact->storage_mode
            : StorageMode::fromLegacyArtifactSource((string) $artifact->storage_source);

        return [
            'workspace_id' => (int) $artifact->workspace_id,
            'storage_mode' => $storageMode->value,
            'size_bytes' => (int) $artifact->size_bytes,
            'deleted_at' => $artifact->deleted_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, int|string|null>
     */
    public function snapshotOriginalArtifact(BackupArtifact $artifact): array
    {
        $originalStorageMode = $artifact->getRawOriginal('storage_mode');
        $originalStorageSource = $artifact->getRawOriginal('storage_source');

        return [
            'workspace_id' => (int) ($artifact->getRawOriginal('workspace_id') ?: $artifact->workspace_id),
            'storage_mode' => StorageMode::fromLegacyArtifactSource(
                is_string($originalStorageMode) && $originalStorageMode !== ''
                    ? $originalStorageMode
                    : (is_string($originalStorageSource) ? $originalStorageSource : null)
            )->value,
            'size_bytes' => (int) ($artifact->getRawOriginal('size_bytes') ?: $artifact->size_bytes),
            'deleted_at' => $artifact->getRawOriginal('deleted_at'),
        ];
    }

    /**
     * @param  array<string, int|string|null>|null  $previousState
     * @param  array<string, mixed>  $metadata
     */
    public function recordArtifactMutation(
        BackupArtifact $artifact,
        ?array $previousState,
        StorageUsageEventType $eventType,
        array $metadata = [],
    ): void {
        $currentState = $this->snapshotArtifact($artifact);

        if ($currentState === null && $previousState === null) {
            return;
        }

        DB::transaction(function () use ($artifact, $previousState, $currentState, $eventType, $metadata): void {
            $previousContributions = $this->contributionsForState($previousState);
            $currentContributions = $this->contributionsForState($currentState);
            $keys = array_values(array_unique(array_merge(array_keys($previousContributions), array_keys($currentContributions))));

            foreach ($keys as $key) {
                [$workspaceId, $storageModeValue] = explode(':', $key, 2);
                $workspaceId = (int) $workspaceId;
                $storageMode = StorageMode::from($storageModeValue);
                $previous = $previousContributions[$key] ?? $this->emptyContribution();
                $current = $currentContributions[$key] ?? $this->emptyContribution();
                $delta = [
                    'used_bytes' => $current['used_bytes'] - $previous['used_bytes'],
                    'deleted_bytes' => $current['deleted_bytes'] - $previous['deleted_bytes'],
                    'artifact_count' => $current['artifact_count'] - $previous['artifact_count'],
                    'deleted_artifact_count' => $current['deleted_artifact_count'] - $previous['deleted_artifact_count'],
                ];

                if (
                    $delta['used_bytes'] === 0
                    && $delta['deleted_bytes'] === 0
                    && $delta['artifact_count'] === 0
                    && $delta['deleted_artifact_count'] === 0
                ) {
                    continue;
                }

                $usage = $this->lockUsage($workspaceId, $storageMode);

                $usage->forceFill([
                    'used_bytes' => max(0, $usage->used_bytes + $delta['used_bytes']),
                    'deleted_bytes' => max(0, $usage->deleted_bytes + $delta['deleted_bytes']),
                    'artifact_count' => max(0, $usage->artifact_count + $delta['artifact_count']),
                    'deleted_artifact_count' => max(0, $usage->deleted_artifact_count + $delta['deleted_artifact_count']),
                ])->save();

                $event = StorageUsageEvent::query()->create([
                    'workspace_id' => $workspaceId,
                    'workspace_storage_usage_id' => $usage->getKey(),
                    'backup_artifact_id' => $artifact->getKey(),
                    'storage_mode' => $storageMode,
                    'event_type' => $eventType,
                    'delta_used_bytes' => $delta['used_bytes'],
                    'delta_deleted_bytes' => $delta['deleted_bytes'],
                    'delta_artifact_count' => $delta['artifact_count'],
                    'delta_deleted_artifact_count' => $delta['deleted_artifact_count'],
                    'resulting_used_bytes' => $usage->used_bytes,
                    'resulting_deleted_bytes' => $usage->deleted_bytes,
                    'resulting_artifact_count' => $usage->artifact_count,
                    'resulting_deleted_artifact_count' => $usage->deleted_artifact_count,
                    'metadata' => array_merge($metadata, [
                        'artifact_public_id' => $artifact->public_id,
                        'storage_path' => $artifact->storage_path,
                    ]),
                    'occurred_at' => now(),
                ]);

                $this->recordManagedStorageAudit($artifact, $storageMode, $eventType, $usage, $event);
            }
        });
    }

    public function recalculateWorkspaceUsage(Workspace $workspace, StorageMode $storageMode): WorkspaceStorageUsage
    {
        return DB::transaction(function () use ($workspace, $storageMode): WorkspaceStorageUsage {
            $usage = $this->lockUsage($workspace->getKey(), $storageMode);
            $aggregate = $this->aggregateUsage($workspace, $storageMode);
            $delta = [
                'used_bytes' => $aggregate['used_bytes'] - $usage->used_bytes,
                'deleted_bytes' => $aggregate['deleted_bytes'] - $usage->deleted_bytes,
                'artifact_count' => $aggregate['artifact_count'] - $usage->artifact_count,
                'deleted_artifact_count' => $aggregate['deleted_artifact_count'] - $usage->deleted_artifact_count,
            ];

            $usage->forceFill([
                'used_bytes' => $aggregate['used_bytes'],
                'deleted_bytes' => $aggregate['deleted_bytes'],
                'artifact_count' => $aggregate['artifact_count'],
                'deleted_artifact_count' => $aggregate['deleted_artifact_count'],
                'last_recalculated_at' => now(),
            ])->save();

            $event = StorageUsageEvent::query()->create([
                'workspace_id' => $workspace->getKey(),
                'workspace_storage_usage_id' => $usage->getKey(),
                'backup_artifact_id' => null,
                'storage_mode' => $storageMode,
                'event_type' => StorageUsageEventType::UsageRecalculated,
                'delta_used_bytes' => $delta['used_bytes'],
                'delta_deleted_bytes' => $delta['deleted_bytes'],
                'delta_artifact_count' => $delta['artifact_count'],
                'delta_deleted_artifact_count' => $delta['deleted_artifact_count'],
                'resulting_used_bytes' => $usage->used_bytes,
                'resulting_deleted_bytes' => $usage->deleted_bytes,
                'resulting_artifact_count' => $usage->artifact_count,
                'resulting_deleted_artifact_count' => $usage->deleted_artifact_count,
                'metadata' => [
                    'recalculated' => true,
                ],
                'occurred_at' => now(),
            ]);

            if ($storageMode === StorageMode::PlatformManaged) {
                $this->auditLogService->record(
                    event: 'managed_storage.usage_recalculated',
                    workspace: $workspace,
                    auditable: $usage,
                    metadata: [
                        'storage_mode' => $storageMode->value,
                        'used_bytes' => $usage->used_bytes,
                        'deleted_bytes' => $usage->deleted_bytes,
                        'artifact_count' => $usage->artifact_count,
                        'deleted_artifact_count' => $usage->deleted_artifact_count,
                        'storage_usage_event_id' => $event->getKey(),
                    ],
                );
            }

            return $usage->fresh();
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function usageSummary(Workspace $workspace, StorageMode $storageMode): array
    {
        $usage = $workspace->storageUsages()
            ->where('storage_mode', $storageMode->value)
            ->first();

        if ($usage === null) {
            $aggregate = $this->aggregateUsage($workspace, $storageMode);

            return [
                'storage_mode' => $storageMode->value,
                'used_bytes' => $aggregate['used_bytes'],
                'deleted_bytes' => $aggregate['deleted_bytes'],
                'artifact_count' => $aggregate['artifact_count'],
                'deleted_artifact_count' => $aggregate['deleted_artifact_count'],
                'last_recalculated_at' => null,
            ];
        }

        return [
            'storage_mode' => $storageMode->value,
            'used_bytes' => (int) $usage->used_bytes,
            'deleted_bytes' => (int) $usage->deleted_bytes,
            'artifact_count' => (int) $usage->artifact_count,
            'deleted_artifact_count' => (int) $usage->deleted_artifact_count,
            'last_recalculated_at' => $usage->last_recalculated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function workspaceSummary(Workspace $workspace, ?int $platformQuotaBytes = null): array
    {
        $customerManaged = $this->usageSummary($workspace, StorageMode::CustomerManaged);
        $platformManaged = $this->usageSummary($workspace, StorageMode::PlatformManaged);
        $remainingBytes = $platformQuotaBytes !== null ? max($platformQuotaBytes - $platformManaged['used_bytes'], 0) : null;

        return [
            'workspace_id' => $workspace->getKey(),
            'customer_managed' => $customerManaged,
            'platform_managed' => array_merge($platformManaged, [
                'total_quota_bytes' => $platformQuotaBytes,
                'remaining_bytes' => $remainingBytes,
            ]),
            'totals' => [
                'used_bytes' => $customerManaged['used_bytes'] + $platformManaged['used_bytes'],
                'deleted_bytes' => $customerManaged['deleted_bytes'] + $platformManaged['deleted_bytes'],
                'artifact_count' => $customerManaged['artifact_count'] + $platformManaged['artifact_count'],
                'deleted_artifact_count' => $customerManaged['deleted_artifact_count'] + $platformManaged['deleted_artifact_count'],
            ],
        ];
    }

    private function lockUsage(int $workspaceId, StorageMode $storageMode): WorkspaceStorageUsage
    {
        $usage = WorkspaceStorageUsage::query()
            ->where('workspace_id', $workspaceId)
            ->where('storage_mode', $storageMode->value)
            ->lockForUpdate()
            ->first();

        if ($usage !== null) {
            return $usage;
        }

        WorkspaceStorageUsage::query()->create([
            'workspace_id' => $workspaceId,
            'storage_mode' => $storageMode,
        ]);

        return WorkspaceStorageUsage::query()
            ->where('workspace_id', $workspaceId)
            ->where('storage_mode', $storageMode->value)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * @param  array<string, int|string|null>|null  $state
     * @return array<string, array<string, int>>
     */
    private function contributionsForState(?array $state): array
    {
        if ($state === null) {
            return [];
        }

        $workspaceId = (int) ($state['workspace_id'] ?? 0);

        if ($workspaceId <= 0) {
            return [];
        }

        $storageMode = StorageMode::from((string) $state['storage_mode']);
        $sizeBytes = max(0, (int) ($state['size_bytes'] ?? 0));
        $deleted = ($state['deleted_at'] ?? null) !== null;

        return [
            $this->key($workspaceId, $storageMode) => [
                'used_bytes' => $deleted ? 0 : $sizeBytes,
                'deleted_bytes' => $deleted ? $sizeBytes : 0,
                'artifact_count' => $deleted ? 0 : 1,
                'deleted_artifact_count' => $deleted ? 1 : 0,
            ],
        ];
    }

    /**
     * @return array{used_bytes: int, deleted_bytes: int, artifact_count: int, deleted_artifact_count: int}
     */
    private function aggregateUsage(Workspace $workspace, StorageMode $storageMode): array
    {
        $baseQuery = BackupArtifact::withTrashed()
            ->where('workspace_id', $workspace->getKey())
            ->where('storage_mode', $storageMode->value);

        return [
            'used_bytes' => (int) (clone $baseQuery)
                ->whereNull('deleted_at')
                ->sum('size_bytes'),
            'deleted_bytes' => (int) (clone $baseQuery)
                ->whereNotNull('deleted_at')
                ->sum('size_bytes'),
            'artifact_count' => (int) (clone $baseQuery)
                ->whereNull('deleted_at')
                ->count(),
            'deleted_artifact_count' => (int) (clone $baseQuery)
                ->whereNotNull('deleted_at')
                ->count(),
        ];
    }

    /**
     * @return array{used_bytes: int, deleted_bytes: int, artifact_count: int, deleted_artifact_count: int}
     */
    private function emptyContribution(): array
    {
        return [
            'used_bytes' => 0,
            'deleted_bytes' => 0,
            'artifact_count' => 0,
            'deleted_artifact_count' => 0,
        ];
    }

    private function key(int $workspaceId, StorageMode $storageMode): string
    {
        return $workspaceId.':'.$storageMode->value;
    }

    private function recordManagedStorageAudit(
        BackupArtifact $artifact,
        StorageMode $storageMode,
        StorageUsageEventType $eventType,
        WorkspaceStorageUsage $usage,
        StorageUsageEvent $event,
    ): void {
        if ($storageMode !== StorageMode::PlatformManaged) {
            return;
        }

        $auditEvent = match ($eventType) {
            StorageUsageEventType::ArtifactDeleted => 'managed_storage.usage_released',
            StorageUsageEventType::ArtifactRestored => 'managed_storage.usage_restored',
            default => 'managed_storage.usage_recorded',
        };

        $this->auditLogService->record(
            event: $auditEvent,
            workspace: $artifact->workspace,
            auditable: $artifact,
            metadata: [
                'storage_mode' => $storageMode->value,
                'artifact_public_id' => $artifact->public_id,
                'storage_usage_event_id' => $event->getKey(),
                'used_bytes' => $usage->used_bytes,
                'deleted_bytes' => $usage->deleted_bytes,
                'artifact_count' => $usage->artifact_count,
                'deleted_artifact_count' => $usage->deleted_artifact_count,
            ],
        );
    }
}
