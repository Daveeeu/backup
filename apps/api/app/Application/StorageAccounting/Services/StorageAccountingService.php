<?php

namespace App\Application\StorageAccounting\Services;

use App\Application\Audit\AuditLogService;
use App\Application\Workspaces\Support\WorkspaceQueryGuard;
use App\Domain\StorageAccounting\Enums\StorageMode;
use App\Domain\StorageAccounting\Enums\StorageUsageEventType;
use App\Models\BackupArtifact;
use App\Models\StorageUsageEvent;
use App\Models\Workspace;
use App\Models\WorkspaceStorageUsage;
use Illuminate\Support\Facades\DB;

class StorageAccountingService
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly WorkspaceQueryGuard $workspaceQueryGuard,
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
                    'reserved_bytes' => 0,
                    'deleted_bytes' => $current['deleted_bytes'] - $previous['deleted_bytes'],
                    'artifact_count' => $current['artifact_count'] - $previous['artifact_count'],
                    'reserved_artifact_count' => 0,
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
                    'reserved_bytes' => max(0, $usage->reserved_bytes + $delta['reserved_bytes']),
                    'deleted_bytes' => max(0, $usage->deleted_bytes + $delta['deleted_bytes']),
                    'artifact_count' => max(0, $usage->artifact_count + $delta['artifact_count']),
                    'reserved_artifact_count' => max(0, $usage->reserved_artifact_count + $delta['reserved_artifact_count']),
                    'deleted_artifact_count' => max(0, $usage->deleted_artifact_count + $delta['deleted_artifact_count']),
                ])->save();

                $event = $this->recordUsageEvent(
                    workspaceId: $workspaceId,
                    usage: $usage,
                    storageMode: $storageMode,
                    eventType: $eventType,
                    delta: $delta,
                    backupArtifactId: $artifact->getKey(),
                    metadata: array_merge($metadata, [
                        'artifact_public_id' => $artifact->public_id,
                        'storage_path' => $artifact->storage_path,
                    ]),
                );

                $this->recordManagedStorageArtifactAudit($artifact, $storageMode, $eventType, $usage, $event);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function reserveCapacity(
        Workspace $workspace,
        StorageMode $storageMode,
        int $bytes,
        int $artifactCount = 1,
        array $metadata = [],
    ): WorkspaceStorageUsage {
        $this->workspaceQueryGuard->ensureWorkspace($workspace, 'storage reservation query');

        return $this->adjustReservation(
            workspace: $workspace,
            storageMode: $storageMode,
            deltaBytes: max($bytes, 0),
            deltaArtifactCount: max($artifactCount, 0),
            eventType: StorageUsageEventType::ReservationCreated,
            metadata: $metadata,
        );
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function releaseReservedCapacity(
        Workspace $workspace,
        StorageMode $storageMode,
        int $bytes,
        int $artifactCount = 1,
        array $metadata = [],
    ): WorkspaceStorageUsage {
        $this->workspaceQueryGuard->ensureWorkspace($workspace, 'storage reservation release query');

        return $this->adjustReservation(
            workspace: $workspace,
            storageMode: $storageMode,
            deltaBytes: -1 * max($bytes, 0),
            deltaArtifactCount: -1 * max($artifactCount, 0),
            eventType: StorageUsageEventType::ReservationReleased,
            metadata: $metadata,
        );
    }

    public function recalculateWorkspaceUsage(Workspace $workspace, StorageMode $storageMode): WorkspaceStorageUsage
    {
        $this->workspaceQueryGuard->ensureWorkspace($workspace, 'workspace usage recalculation');

        return DB::transaction(function () use ($workspace, $storageMode): WorkspaceStorageUsage {
            $usage = $this->lockUsage($workspace->getKey(), $storageMode);
            $aggregate = $this->aggregateUsage($workspace, $storageMode);
            $delta = [
                'used_bytes' => $aggregate['used_bytes'] - $usage->used_bytes,
                'reserved_bytes' => 0,
                'deleted_bytes' => $aggregate['deleted_bytes'] - $usage->deleted_bytes,
                'artifact_count' => $aggregate['artifact_count'] - $usage->artifact_count,
                'reserved_artifact_count' => 0,
                'deleted_artifact_count' => $aggregate['deleted_artifact_count'] - $usage->deleted_artifact_count,
            ];

            $usage->forceFill([
                'used_bytes' => $aggregate['used_bytes'],
                'deleted_bytes' => $aggregate['deleted_bytes'],
                'artifact_count' => $aggregate['artifact_count'],
                'deleted_artifact_count' => $aggregate['deleted_artifact_count'],
                'last_recalculated_at' => now(),
            ])->save();

            $event = $this->recordUsageEvent(
                workspaceId: $workspace->getKey(),
                usage: $usage,
                storageMode: $storageMode,
                eventType: StorageUsageEventType::UsageRecalculated,
                delta: $delta,
                metadata: [
                    'recalculated' => true,
                ],
            );

            if ($storageMode === StorageMode::PlatformManaged) {
                $this->auditLogService->record(
                    event: 'managed_storage.usage_recalculated',
                    workspace: $workspace,
                    auditable: $usage,
                    metadata: [
                        'storage_mode' => $storageMode->value,
                        'used_bytes' => $usage->used_bytes,
                        'reserved_bytes' => $usage->reserved_bytes,
                        'deleted_bytes' => $usage->deleted_bytes,
                        'artifact_count' => $usage->artifact_count,
                        'reserved_artifact_count' => $usage->reserved_artifact_count,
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
        $this->workspaceQueryGuard->ensureWorkspace($workspace, 'workspace usage summary query');

        $usage = $workspace->storageUsages()
            ->where('storage_mode', $storageMode->value)
            ->first();

        if ($usage === null) {
            $aggregate = $this->aggregateUsage($workspace, $storageMode);

            return [
                'storage_mode' => $storageMode->value,
                'used_bytes' => $aggregate['used_bytes'],
                'reserved_bytes' => 0,
                'consumed_bytes' => $aggregate['used_bytes'],
                'deleted_bytes' => $aggregate['deleted_bytes'],
                'artifact_count' => $aggregate['artifact_count'],
                'reserved_artifact_count' => 0,
                'deleted_artifact_count' => $aggregate['deleted_artifact_count'],
                'last_recalculated_at' => null,
            ];
        }

        return [
            'storage_mode' => $storageMode->value,
            'used_bytes' => (int) $usage->used_bytes,
            'reserved_bytes' => (int) $usage->reserved_bytes,
            'consumed_bytes' => (int) $usage->used_bytes + (int) $usage->reserved_bytes,
            'deleted_bytes' => (int) $usage->deleted_bytes,
            'artifact_count' => (int) $usage->artifact_count,
            'reserved_artifact_count' => (int) $usage->reserved_artifact_count,
            'deleted_artifact_count' => (int) $usage->deleted_artifact_count,
            'last_recalculated_at' => $usage->last_recalculated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function workspaceSummary(Workspace $workspace, ?int $platformQuotaBytes = null): array
    {
        $this->workspaceQueryGuard->ensureWorkspace($workspace, 'workspace storage summary query');

        $customerManaged = $this->usageSummary($workspace, StorageMode::CustomerManaged);
        $platformManaged = $this->usageSummary($workspace, StorageMode::PlatformManaged);
        $remainingBytes = $platformQuotaBytes !== null
            ? max($platformQuotaBytes - $platformManaged['consumed_bytes'], 0)
            : null;

        return [
            'workspace_id' => $workspace->getKey(),
            'customer_managed' => $customerManaged,
            'platform_managed' => array_merge($platformManaged, [
                'total_quota_bytes' => $platformQuotaBytes,
                'remaining_bytes' => $remainingBytes,
            ]),
            'totals' => [
                'used_bytes' => $customerManaged['used_bytes'] + $platformManaged['used_bytes'],
                'reserved_bytes' => $customerManaged['reserved_bytes'] + $platformManaged['reserved_bytes'],
                'consumed_bytes' => $customerManaged['consumed_bytes'] + $platformManaged['consumed_bytes'],
                'deleted_bytes' => $customerManaged['deleted_bytes'] + $platformManaged['deleted_bytes'],
                'artifact_count' => $customerManaged['artifact_count'] + $platformManaged['artifact_count'],
                'reserved_artifact_count' => $customerManaged['reserved_artifact_count'] + $platformManaged['reserved_artifact_count'],
                'deleted_artifact_count' => $customerManaged['deleted_artifact_count'] + $platformManaged['deleted_artifact_count'],
            ],
        ];
    }

    public function lockUsageRecord(Workspace $workspace, StorageMode $storageMode): WorkspaceStorageUsage
    {
        $this->workspaceQueryGuard->ensureWorkspace($workspace, 'workspace usage lock query');

        return $this->lockUsage($workspace->getKey(), $storageMode);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function adjustReservation(
        Workspace $workspace,
        StorageMode $storageMode,
        int $deltaBytes,
        int $deltaArtifactCount,
        StorageUsageEventType $eventType,
        array $metadata = [],
    ): WorkspaceStorageUsage {
        return DB::transaction(function () use (
            $workspace,
            $storageMode,
            $deltaBytes,
            $deltaArtifactCount,
            $eventType,
            $metadata,
        ): WorkspaceStorageUsage {
            $usage = $this->lockUsage($workspace->getKey(), $storageMode);

            if ($deltaBytes === 0 && $deltaArtifactCount === 0) {
                return $usage;
            }

            $usage->forceFill([
                'reserved_bytes' => max(0, $usage->reserved_bytes + $deltaBytes),
                'reserved_artifact_count' => max(0, $usage->reserved_artifact_count + $deltaArtifactCount),
            ])->save();

            $event = $this->recordUsageEvent(
                workspaceId: $workspace->getKey(),
                usage: $usage,
                storageMode: $storageMode,
                eventType: $eventType,
                delta: [
                    'used_bytes' => 0,
                    'reserved_bytes' => $deltaBytes,
                    'deleted_bytes' => 0,
                    'artifact_count' => 0,
                    'reserved_artifact_count' => $deltaArtifactCount,
                    'deleted_artifact_count' => 0,
                ],
                metadata: $metadata,
            );

            $this->recordManagedStorageReservationAudit(
                workspace: $workspace,
                usage: $usage,
                storageMode: $storageMode,
                eventType: $eventType,
                event: $event,
                metadata: $metadata,
            );

            return $usage->fresh();
        });
    }

    private function lockUsage(int $workspaceId, StorageMode $storageMode): WorkspaceStorageUsage
    {
        $usage = WorkspaceStorageUsage::query()
            ->forWorkspace($workspaceId)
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
            ->forWorkspace($workspaceId)
            ->where('storage_mode', $storageMode->value)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $delta
     * @param  array<string, mixed>  $metadata
     */
    private function recordUsageEvent(
        int $workspaceId,
        WorkspaceStorageUsage $usage,
        StorageMode $storageMode,
        StorageUsageEventType $eventType,
        array $delta,
        ?int $backupArtifactId = null,
        array $metadata = [],
    ): StorageUsageEvent {
        return StorageUsageEvent::query()->create([
            'workspace_id' => $workspaceId,
            'workspace_storage_usage_id' => $usage->getKey(),
            'backup_artifact_id' => $backupArtifactId,
            'storage_mode' => $storageMode,
            'event_type' => $eventType,
            'delta_used_bytes' => (int) ($delta['used_bytes'] ?? 0),
            'delta_reserved_bytes' => (int) ($delta['reserved_bytes'] ?? 0),
            'delta_deleted_bytes' => (int) ($delta['deleted_bytes'] ?? 0),
            'delta_artifact_count' => (int) ($delta['artifact_count'] ?? 0),
            'delta_reserved_artifact_count' => (int) ($delta['reserved_artifact_count'] ?? 0),
            'delta_deleted_artifact_count' => (int) ($delta['deleted_artifact_count'] ?? 0),
            'resulting_used_bytes' => (int) $usage->used_bytes,
            'resulting_reserved_bytes' => (int) $usage->reserved_bytes,
            'resulting_deleted_bytes' => (int) $usage->deleted_bytes,
            'resulting_artifact_count' => (int) $usage->artifact_count,
            'resulting_reserved_artifact_count' => (int) $usage->reserved_artifact_count,
            'resulting_deleted_artifact_count' => (int) $usage->deleted_artifact_count,
            'metadata' => $metadata,
            'occurred_at' => now(),
        ]);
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
            ->forWorkspace($workspace->getKey())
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

    private function recordManagedStorageArtifactAudit(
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
                'reserved_bytes' => $usage->reserved_bytes,
                'deleted_bytes' => $usage->deleted_bytes,
                'artifact_count' => $usage->artifact_count,
                'reserved_artifact_count' => $usage->reserved_artifact_count,
                'deleted_artifact_count' => $usage->deleted_artifact_count,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function recordManagedStorageReservationAudit(
        Workspace $workspace,
        WorkspaceStorageUsage $usage,
        StorageMode $storageMode,
        StorageUsageEventType $eventType,
        StorageUsageEvent $event,
        array $metadata = [],
    ): void {
        if ($storageMode !== StorageMode::PlatformManaged) {
            return;
        }

        $auditEvent = match ($eventType) {
            StorageUsageEventType::ReservationReleased => 'managed_storage.reservation_released',
            default => 'managed_storage.reservation_recorded',
        };

        $this->auditLogService->record(
            event: $auditEvent,
            workspace: $workspace,
            auditable: $usage,
            metadata: array_merge($metadata, [
                'storage_mode' => $storageMode->value,
                'storage_usage_event_id' => $event->getKey(),
                'used_bytes' => $usage->used_bytes,
                'reserved_bytes' => $usage->reserved_bytes,
                'deleted_bytes' => $usage->deleted_bytes,
                'artifact_count' => $usage->artifact_count,
                'reserved_artifact_count' => $usage->reserved_artifact_count,
                'deleted_artifact_count' => $usage->deleted_artifact_count,
            ]),
        );
    }
}
