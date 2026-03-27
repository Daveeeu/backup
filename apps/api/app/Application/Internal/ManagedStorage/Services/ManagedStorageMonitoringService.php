<?php

namespace App\Application\Internal\ManagedStorage\Services;

use App\Application\Legal\Services\WorkspaceLegalDocumentService;
use App\Application\Subscriptions\Services\WorkspacePlanResolver;
use App\Domain\Backups\Enums\BackupArtifactPurgeStatus;
use App\Domain\ManagedStorage\Enums\ManagedStorageRetentionState;
use App\Domain\ManagedStorage\Enums\ManagedStorageUsageState;
use App\Domain\StorageAccounting\Enums\StorageMode;
use App\Domain\StorageTargets\Enums\StorageTargetSource;
use App\Domain\Subscriptions\Enums\PlanFeatureKey;
use App\Domain\Subscriptions\Enums\PlanLimitKey;
use App\Models\AuditLog;
use App\Models\BackupArtifact;
use App\Models\Plan;
use App\Models\StorageTarget;
use App\Models\Workspace;
use App\Models\WorkspaceLegalAcceptance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ManagedStorageMonitoringService
{
    private const BYTES_PER_GIGABYTE = 1024 * 1024 * 1024;

    public function __construct(
        private readonly WorkspacePlanResolver $planResolver,
        private readonly WorkspaceLegalDocumentService $workspaceLegalDocuments,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function overview(array $filters = []): array
    {
        $limit = min(max((int) ($filters['limit'] ?? 10), 1), 100);
        $context = $this->workspaceContext($filters);
        $rows = $context['rows'];

        return [
            'generated_at' => now()->toIso8601String(),
            'filters' => $this->normalizedFilters($filters),
            'stats' => [
                'monitored_workspaces' => $rows->count(),
                'active_workspaces' => $rows->where('managed_storage.active', true)->count(),
                'pending_acceptance_workspaces' => $rows->where('legal.status', 'pending')->count(),
                'quota_warning_workspaces' => $rows->filter(
                    fn (array $row): bool => in_array($row['managed_storage']['usage_state'], [
                        ManagedStorageUsageState::Warning->value,
                        ManagedStorageUsageState::Exhausted->value,
                    ], true)
                )->count(),
                'retention_attention_workspaces' => $rows->filter(
                    fn (array $row): bool => $row['managed_storage']['retention_state'] !== ManagedStorageRetentionState::Healthy->value
                )->count(),
                'total_used_bytes' => $rows->sum(fn (array $row): int => (int) $row['managed_storage']['used_bytes']),
                'total_reserved_bytes' => $rows->sum(fn (array $row): int => (int) $row['managed_storage']['reserved_bytes']),
                'total_deleted_bytes' => $rows->sum(fn (array $row): int => (int) $row['managed_storage']['deleted_bytes']),
                'total_artifact_count' => $rows->sum(fn (array $row): int => (int) $row['managed_storage']['artifact_count']),
            ],
            'plan_breakdown' => $rows
                ->groupBy('plan.code')
                ->map(function (Collection $group): array {
                    $first = $group->first();

                    return [
                        'plan_code' => $first['plan']['code'],
                        'plan_name' => $first['plan']['name'],
                        'workspace_count' => $group->count(),
                        'active_workspace_count' => $group->where('managed_storage.active', true)->count(),
                        'used_bytes' => $group->sum(fn (array $row): int => (int) $row['managed_storage']['used_bytes']),
                        'reserved_bytes' => $group->sum(fn (array $row): int => (int) $row['managed_storage']['reserved_bytes']),
                        'deleted_bytes' => $group->sum(fn (array $row): int => (int) $row['managed_storage']['deleted_bytes']),
                    ];
                })
                ->values()
                ->sortBy('plan_name')
                ->values()
                ->all(),
            'workspaces' => $rows->take($limit)->values()->all(),
            'usage_leaderboard' => $rows
                ->sortByDesc(fn (array $row): int => (int) $row['managed_storage']['consumed_bytes'])
                ->take(min($limit, 12))
                ->values()
                ->all(),
            'acceptance_summary' => $this->acceptanceSummaryPayload($rows, $context['documents']),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{filters: array<string, mixed>, total: int, workspaces: list<array<string, mixed>>}
     */
    public function workspaces(array $filters = []): array
    {
        $limit = min(max((int) ($filters['limit'] ?? 25), 1), 100);
        $context = $this->workspaceContext($filters);

        return [
            'filters' => $this->normalizedFilters($filters),
            'total' => $context['rows']->count(),
            'workspaces' => $context['rows']->take($limit)->values()->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{filters: array<string, mixed>, total: int, workspaces: list<array<string, mixed>>}
     */
    public function usageLeaderboard(array $filters = []): array
    {
        $limit = min(max((int) ($filters['limit'] ?? 15), 1), 100);
        $context = $this->workspaceContext($filters);
        $rows = $context['rows']
            ->sortByDesc(fn (array $row): int => (int) $row['managed_storage']['consumed_bytes'])
            ->values();

        return [
            'filters' => $this->normalizedFilters($filters),
            'total' => $rows->count(),
            'workspaces' => $rows->take($limit)->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function acceptanceSummary(array $filters = []): array
    {
        $context = $this->workspaceContext($filters);
        $workspaceIds = $context['rows']->pluck('workspace.id')->all();
        $recentAcceptances = collect();
        $documentIds = $context['documents']->pluck('document_id')->all();

        if ($workspaceIds !== [] && $documentIds !== []) {
            $recentAcceptances = WorkspaceLegalAcceptance::query()
                ->with([
                    'workspace:id,name,slug',
                    'user:id,name,email',
                    'document:id,code',
                    'version:id,legal_document_id,version,title,published_at',
                ])
                ->whereIn('workspace_id', $workspaceIds)
                ->whereIn('legal_document_id', $documentIds)
                ->orderByDesc('accepted_at')
                ->orderByDesc('id')
                ->limit(20)
                ->get();
        }

        return array_merge(
            $this->acceptanceSummaryPayload($context['rows'], $context['documents']),
            [
                'recent_acceptances' => $recentAcceptances->map(function (WorkspaceLegalAcceptance $acceptance): array {
                    return [
                        'workspace' => [
                            'id' => $acceptance->workspace?->getKey(),
                            'name' => $acceptance->workspace?->name,
                            'slug' => $acceptance->workspace?->slug,
                        ],
                        'document_code' => $acceptance->document?->code,
                        'document_title' => $acceptance->version?->title,
                        'document_version' => $acceptance->version?->version,
                        'accepted_at' => $acceptance->accepted_at?->toIso8601String(),
                        'accepted_by' => $acceptance->user === null ? null : [
                            'id' => $acceptance->user->getKey(),
                            'name' => $acceptance->user->name,
                            'email' => $acceptance->user->email,
                        ],
                    ];
                })->all(),
            ]
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function expiringArtifacts(array $filters = []): array
    {
        $limit = min(max((int) ($filters['limit'] ?? 25), 1), 100);
        $windowDays = min(max((int) ($filters['window_days'] ?? 14), 1), 90);
        $context = $this->workspaceContext($filters);
        $workspaceIds = $context['rows']->pluck('workspace.id')->all();

        $baseQuery = BackupArtifact::query()
            ->with([
                'workspace.currentSubscription.plan',
                'policy',
                'agent',
            ])
            ->whereIn('workspace_id', $workspaceIds)
            ->where('storage_mode', StorageMode::PlatformManaged->value)
            ->whereNull('deleted_at')
            ->whereNotNull('retention_expires_at')
            ->where('retention_expires_at', '<=', now()->addDays($windowDays))
            ->orderBy('retention_expires_at')
            ->orderBy('id');

        $artifacts = $workspaceIds === [] ? collect() : (clone $baseQuery)->limit($limit)->get();

        return [
            'window_days' => $windowDays,
            'summary' => [
                'expiring_artifact_count' => $workspaceIds === []
                    ? 0
                    : (clone $baseQuery)->count(),
                'expired_artifact_count' => $workspaceIds === []
                    ? 0
                    : (clone $baseQuery)->where('retention_expires_at', '<=', now())->count(),
            ],
            'artifacts' => $artifacts->map(fn (BackupArtifact $artifact): array => $this->serializeArtifact($artifact))->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function purgeQueue(array $filters = []): array
    {
        $limit = min(max((int) ($filters['limit'] ?? 25), 1), 100);
        $context = $this->workspaceContext($filters);
        $workspaceIds = $context['rows']->pluck('workspace.id')->all();
        $staleBefore = now()->subSeconds(max((int) config('backups.artifact_purge_stale_after_seconds', 1800), 60));

        $baseQuery = BackupArtifact::withTrashed()
            ->with([
                'workspace.currentSubscription.plan',
                'policy',
                'agent',
            ])
            ->whereIn('workspace_id', $workspaceIds)
            ->where('storage_mode', StorageMode::PlatformManaged->value)
            ->whereIn('purge_status', [
                BackupArtifactPurgeStatus::Queued->value,
                BackupArtifactPurgeStatus::Failed->value,
            ])
            ->orderByRaw('COALESCE(purge_scheduled_at, purge_requested_at, updated_at) ASC')
            ->orderBy('id');

        $artifacts = $workspaceIds === [] ? collect() : (clone $baseQuery)->limit($limit)->get();

        return [
            'summary' => [
                'queued_artifact_count' => $workspaceIds === []
                    ? 0
                    : (clone $baseQuery)->where('purge_status', BackupArtifactPurgeStatus::Queued->value)->count(),
                'failed_artifact_count' => $workspaceIds === []
                    ? 0
                    : (clone $baseQuery)->where('purge_status', BackupArtifactPurgeStatus::Failed->value)->count(),
                'stale_queued_artifact_count' => $workspaceIds === []
                    ? 0
                    : (clone $baseQuery)
                        ->where('purge_status', BackupArtifactPurgeStatus::Queued->value)
                        ->whereNotNull('purge_requested_at')
                        ->where('purge_requested_at', '<=', $staleBefore)
                        ->count(),
                'next_scheduled_purge_at' => $workspaceIds === []
                    ? null
                    : (clone $baseQuery)->min('purge_scheduled_at'),
            ],
            'artifacts' => $artifacts->map(function (BackupArtifact $artifact) use ($staleBefore): array {
                $payload = $this->serializeArtifact($artifact);
                $payload['purge']['is_stale'] = $artifact->purge_status === BackupArtifactPurgeStatus::Queued
                    && $artifact->purge_requested_at !== null
                    && $artifact->purge_requested_at->lte($staleBefore);

                return $payload;
            })->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function auditSummary(array $filters = []): array
    {
        $days = min(max((int) ($filters['days'] ?? 30), 1), 90);
        $workspaceIds = $this->workspaceContext($filters)['rows']->pluck('workspace.id')->all();
        $query = AuditLog::query()
            ->with([
                'workspace:id,name,slug',
                'actor:id,name,email',
            ])
            ->whereIn('workspace_id', $workspaceIds)
            ->where('created_at', '>=', now()->subDays($days))
            ->where(function (Builder $builder): void {
                $builder
                    ->where('event', 'like', 'managed_storage.%')
                    ->orWhereIn('event', [
                        'backup_artifact.purge_queued',
                        'backup_artifact.purged',
                        'backup_artifact.purge_failed',
                    ])
                    ->orWhere(function (Builder $legalBuilder): void {
                        $legalBuilder
                            ->where('event', 'legal_document.accepted')
                            ->where('metadata->feature_key', PlanFeatureKey::ManagedStorageEnabled->value);
                    });
            });

        $breakdown = $workspaceIds === []
            ? collect()
            : (clone $query)
                ->selectRaw('event, COUNT(*) as aggregate')
                ->groupBy('event')
                ->orderByDesc('aggregate')
                ->orderBy('event')
                ->get();

        $events = $workspaceIds === [] ? collect() : (clone $query)
            ->latest('created_at')
            ->latest('id')
            ->limit(25)
            ->get();

        return [
            'days' => $days,
            'total_events' => $workspaceIds === [] ? 0 : (clone $query)->count(),
            'event_breakdown' => $breakdown->map(fn (AuditLog $log): array => [
                'event' => $log->event,
                'count' => (int) $log->aggregate,
            ])->all(),
            'events' => $events->map(fn (AuditLog $event): array => [
                'id' => $event->getKey(),
                'event' => $event->event,
                'created_at' => $event->created_at?->toIso8601String(),
                'workspace' => $event->workspace === null ? null : [
                    'id' => $event->workspace->getKey(),
                    'name' => $event->workspace->name,
                    'slug' => $event->workspace->slug,
                ],
                'actor' => $event->actor === null ? null : [
                    'id' => $event->actor->getKey(),
                    'name' => $event->actor->name,
                    'email' => $event->actor->email,
                ],
                'metadata' => $event->metadata ?? new \stdClass,
            ])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{rows: Collection<int, array<string, mixed>>, documents: Collection<int, array<string, mixed>>}
     */
    private function workspaceContext(array $filters): array
    {
        $windowDays = min(max((int) ($filters['window_days'] ?? 14), 1), 90);
        $now = now();
        $requiredDocuments = $this->requiredManagedStorageDocuments();
        $requiredVersionIds = $requiredDocuments->pluck('id')->all();
        $requiredDocumentCodes = $requiredDocuments->pluck('code')->all();
        $documentCodeByVersionId = $requiredDocuments
            ->mapWithKeys(fn (array $document): array => [$document['id'] => $document['code']]);
        $eligiblePlanCodes = Plan::query()
            ->where('is_active', true)
            ->get()
            ->filter(fn (Plan $plan): bool => $this->planResolver->resolveFeature($plan, PlanFeatureKey::ManagedStorageEnabled))
            ->pluck('code')
            ->all();

        $workspaces = Workspace::query()
            ->with([
                'currentSubscription.plan',
                'storageUsages' => fn ($query) => $query->where('storage_mode', StorageMode::PlatformManaged->value),
                'storageTargets' => fn ($query) => $query
                    ->where('source', StorageTargetSource::PlatformManaged->value)
                    ->latest('id'),
            ])
            ->withCount([
                'backupArtifacts as active_platform_artifact_count' => fn ($query) => $query
                    ->where('storage_mode', StorageMode::PlatformManaged->value)
                    ->whereNull('deleted_at'),
                'backupArtifacts as expiring_platform_artifact_count' => fn ($query) => $query
                    ->where('storage_mode', StorageMode::PlatformManaged->value)
                    ->whereNull('deleted_at')
                    ->whereNotNull('retention_expires_at')
                    ->whereBetween('retention_expires_at', [$now, $now->copy()->addDays($windowDays)]),
                'backupArtifacts as expired_platform_artifact_count' => fn ($query) => $query
                    ->where('storage_mode', StorageMode::PlatformManaged->value)
                    ->whereNull('deleted_at')
                    ->whereNotNull('retention_expires_at')
                    ->where('retention_expires_at', '<=', $now),
                'backupArtifacts as purge_queued_artifact_count' => fn ($query) => $query
                    ->withTrashed()
                    ->where('storage_mode', StorageMode::PlatformManaged->value)
                    ->where('purge_status', BackupArtifactPurgeStatus::Queued->value),
                'backupArtifacts as purge_failed_artifact_count' => fn ($query) => $query
                    ->withTrashed()
                    ->where('storage_mode', StorageMode::PlatformManaged->value)
                    ->where('purge_status', BackupArtifactPurgeStatus::Failed->value),
            ])
            ->when(
                filled($filters['plan'] ?? null),
                fn (Builder $query) => $query->whereHas(
                    'currentSubscription.plan',
                    fn (Builder $planQuery) => $planQuery->where('code', $filters['plan'])
                ),
            )
            ->where(function (Builder $builder) use ($eligiblePlanCodes, $requiredVersionIds): void {
                $builder
                    ->whereHas(
                        'storageTargets',
                        fn (Builder $query) => $query->where('source', StorageTargetSource::PlatformManaged->value)
                    )
                    ->orWhereHas(
                        'storageUsages',
                        fn (Builder $query) => $query->where('storage_mode', StorageMode::PlatformManaged->value)
                    )
                    ->orWhereHas('backupArtifacts', function (Builder $query): void {
                        $query
                            ->withTrashed()
                            ->where('storage_mode', StorageMode::PlatformManaged->value);
                    });

                if ($requiredVersionIds !== []) {
                    $builder->orWhereHas(
                        'legalAcceptances',
                        fn (Builder $query) => $query->whereIn('legal_document_version_id', $requiredVersionIds)
                    );
                }

                if ($eligiblePlanCodes !== []) {
                    $builder->orWhereHas(
                        'currentSubscription.plan',
                        fn (Builder $query) => $query->whereIn('code', $eligiblePlanCodes)
                    );
                }
            })
            ->get();

        $acceptancesByWorkspace = $this->acceptancesByWorkspace($workspaces->modelKeys(), $requiredVersionIds);
        $rows = $workspaces
            ->map(function (Workspace $workspace) use (
                $acceptancesByWorkspace,
                $requiredDocuments,
                $requiredDocumentCodes,
                $documentCodeByVersionId
            ): array {
                $plan = $this->planResolver->resolvePlan($workspace);
                $featureEnabled = $this->planResolver->resolveFeature($plan, PlanFeatureKey::ManagedStorageEnabled);
                $quotaGb = $this->planResolver->resolveLimit($plan, PlanLimitKey::ManagedStorageQuotaGb);
                $quotaBytes = $quotaGb !== null ? $quotaGb * self::BYTES_PER_GIGABYTE : null;
                $retentionLimitDays = $this->planResolver->resolveLimit($plan, PlanLimitKey::ArtifactRetentionDays);
                $usage = $workspace->storageUsages->first();
                $usedBytes = (int) ($usage?->used_bytes ?? 0);
                $reservedBytes = (int) ($usage?->reserved_bytes ?? 0);
                $consumedBytes = $usedBytes + $reservedBytes;
                $remainingBytes = $quotaBytes !== null ? max($quotaBytes - $consumedBytes, 0) : null;
                $usagePercentage = $quotaBytes !== null && $quotaBytes > 0
                    ? min((int) round(($consumedBytes / $quotaBytes) * 100), 100)
                    : null;
                $usageState = $this->usageState($quotaBytes, $consumedBytes, $remainingBytes, $reservedBytes);
                $retentionState = $this->retentionState(
                    (int) $workspace->purge_failed_artifact_count,
                    (int) $workspace->expired_platform_artifact_count,
                    (int) $workspace->purge_queued_artifact_count,
                    (int) $workspace->expiring_platform_artifact_count,
                );
                $acceptances = $acceptancesByWorkspace->get($workspace->getKey(), collect());
                $acceptedCodes = $acceptances
                    ->pluck('legal_document_version_id')
                    ->map(fn (int $versionId): ?string => $documentCodeByVersionId->get($versionId))
                    ->filter()
                    ->values()
                    ->all();
                $missingCodes = array_values(array_diff($requiredDocumentCodes, $acceptedCodes));
                $acceptanceStatus = $requiredDocuments->isEmpty()
                    ? 'not_required'
                    : ($missingCodes === [] ? 'accepted' : ($acceptances->isEmpty() ? 'missing' : 'pending'));
                /** @var WorkspaceLegalAcceptance|null $latestAcceptance */
                $latestAcceptance = $acceptances
                    ->sortByDesc(fn (WorkspaceLegalAcceptance $acceptance): string => (string) $acceptance->accepted_at)
                    ->first();
                /** @var StorageTarget|null $target */
                $target = $workspace->storageTargets->first();
                $targetReady = $target !== null;
                $active = $targetReady || $consumedBytes > 0 || (int) $workspace->active_platform_artifact_count > 0;

                return [
                    'workspace' => [
                        'id' => $workspace->getKey(),
                        'name' => $workspace->name,
                        'slug' => $workspace->slug,
                        'created_at' => $workspace->created_at?->toIso8601String(),
                    ],
                    'plan' => [
                        'code' => $plan->code,
                        'name' => $plan->name,
                    ],
                    'activation_state' => $this->activationState(
                        featureEnabled: $featureEnabled,
                        acceptanceStatus: $acceptanceStatus,
                        targetReady: $targetReady,
                        active: $active,
                        usageState: $usageState->value,
                    ),
                    'managed_storage' => [
                        'feature_enabled' => $featureEnabled,
                        'active' => $active,
                        'target_ready' => $targetReady,
                        'target' => $target === null ? null : [
                            'id' => $target->getKey(),
                            'name' => $target->name,
                            'provider' => $target->provider,
                            'bucket' => $target->bucket,
                            'region' => $target->region,
                            'endpoint' => $target->endpoint,
                            'prefix' => $target->prefix,
                        ],
                        'quota_gb' => $quotaGb,
                        'quota_bytes' => $quotaBytes,
                        'used_bytes' => $usedBytes,
                        'reserved_bytes' => $reservedBytes,
                        'consumed_bytes' => $consumedBytes,
                        'remaining_bytes' => $remainingBytes,
                        'usage_percentage' => $usagePercentage,
                        'usage_state' => $usageState->value,
                        'artifact_count' => (int) ($usage?->artifact_count ?? 0),
                        'reserved_artifact_count' => (int) ($usage?->reserved_artifact_count ?? 0),
                        'deleted_bytes' => (int) ($usage?->deleted_bytes ?? 0),
                        'deleted_artifact_count' => (int) ($usage?->deleted_artifact_count ?? 0),
                        'expiring_artifact_count' => (int) $workspace->expiring_platform_artifact_count,
                        'expired_artifact_count' => (int) $workspace->expired_platform_artifact_count,
                        'purge_queued_count' => (int) $workspace->purge_queued_artifact_count,
                        'purge_failed_count' => (int) $workspace->purge_failed_artifact_count,
                        'retention_limit_days' => $retentionLimitDays,
                        'retention_state' => $retentionState->value,
                        'last_recalculated_at' => $usage?->last_recalculated_at?->toIso8601String(),
                    ],
                    'legal' => [
                        'status' => $acceptanceStatus,
                        'required_document_count' => $requiredDocuments->count(),
                        'accepted_document_count' => $acceptances->count(),
                        'missing_document_codes' => $missingCodes,
                        'last_accepted_at' => $latestAcceptance?->accepted_at?->toIso8601String(),
                        'last_accepted_by' => $latestAcceptance?->user === null ? null : [
                            'id' => $latestAcceptance->user->getKey(),
                            'name' => $latestAcceptance->user->name,
                            'email' => $latestAcceptance->user->email,
                        ],
                    ],
                ];
            })
            ->filter(fn (array $row): bool => $this->matchesFilters($row, $filters))
            ->sortByDesc(fn (array $row): int => (int) $row['managed_storage']['consumed_bytes'])
            ->values();

        return [
            'rows' => $rows,
            'documents' => $requiredDocuments,
        ];
    }

    /**
     * @param  list<int>  $workspaceIds
     * @param  list<int>  $requiredVersionIds
     * @return Collection<int, Collection<int, WorkspaceLegalAcceptance>>
     */
    private function acceptancesByWorkspace(array $workspaceIds, array $requiredVersionIds): Collection
    {
        if ($workspaceIds === [] || $requiredVersionIds === []) {
            return collect();
        }

        return WorkspaceLegalAcceptance::query()
            ->with('user:id,name,email')
            ->whereIn('workspace_id', $workspaceIds)
            ->whereIn('legal_document_version_id', $requiredVersionIds)
            ->orderByDesc('accepted_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy(fn (WorkspaceLegalAcceptance $acceptance): string => $acceptance->workspace_id.'-'.$acceptance->legal_document_version_id)
            ->map(fn (Collection $group): WorkspaceLegalAcceptance => $group->first())
            ->values()
            ->groupBy('workspace_id');
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function requiredManagedStorageDocuments(): Collection
    {
        return collect(
            $this->workspaceLegalDocuments->requiredCurrentVersionsForFeature(PlanFeatureKey::ManagedStorageEnabled)
        )
            ->map(function ($version): array {
                $version->loadMissing('document');

                return [
                    'id' => $version->getKey(),
                    'document_id' => $version->document?->getKey(),
                    'code' => $version->document?->code,
                    'title' => $version->title,
                    'version' => $version->version,
                    'published_at' => $version->published_at?->toIso8601String(),
                ];
            })
            ->filter(fn (array $document): bool => filled($document['code']))
            ->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  Collection<int, array<string, mixed>>  $documents
     * @return array<string, mixed>
     */
    private function acceptanceSummaryPayload(Collection $rows, Collection $documents): array
    {
        return [
            'totals' => [
                'workspace_count' => $rows->count(),
                'accepted_workspaces' => $rows->where('legal.status', 'accepted')->count(),
                'pending_workspaces' => $rows->where('legal.status', 'pending')->count(),
                'missing_workspaces' => $rows->where('legal.status', 'missing')->count(),
                'not_required_workspaces' => $rows->where('legal.status', 'not_required')->count(),
            ],
            'documents' => $documents
                ->map(function (array $document) use ($rows): array {
                    return [
                        'code' => $document['code'],
                        'title' => $document['title'],
                        'version' => $document['version'],
                        'published_at' => $document['published_at'],
                        'accepted_workspace_count' => $rows->filter(
                            fn (array $row): bool => ! in_array($document['code'], $row['legal']['missing_document_codes'], true)
                                && $row['legal']['status'] !== 'not_required'
                        )->count(),
                        'pending_workspace_count' => $rows->filter(
                            fn (array $row): bool => in_array($document['code'], $row['legal']['missing_document_codes'], true)
                        )->count(),
                    ];
                })
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function normalizedFilters(array $filters): array
    {
        return [
            'plan' => $filters['plan'] ?? null,
            'acceptance_status' => $filters['acceptance_status'] ?? null,
            'usage_state' => $filters['usage_state'] ?? null,
            'retention_status' => $filters['retention_status'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $filters
     */
    private function matchesFilters(array $row, array $filters): bool
    {
        if (filled($filters['acceptance_status'] ?? null) && $row['legal']['status'] !== $filters['acceptance_status']) {
            return false;
        }

        if (filled($filters['usage_state'] ?? null) && $row['managed_storage']['usage_state'] !== $filters['usage_state']) {
            return false;
        }

        if (filled($filters['retention_status'] ?? null) && $row['managed_storage']['retention_state'] !== $filters['retention_status']) {
            return false;
        }

        return true;
    }

    private function usageState(
        ?int $quotaBytes,
        int $consumedBytes,
        ?int $remainingBytes,
        int $reservedBytes,
    ): ManagedStorageUsageState {
        if ($consumedBytes <= 0) {
            return ManagedStorageUsageState::Empty;
        }

        if ($quotaBytes !== null && $remainingBytes !== null && $remainingBytes <= 0) {
            return ManagedStorageUsageState::Exhausted;
        }

        if ($quotaBytes !== null && $quotaBytes > 0 && (($consumedBytes / $quotaBytes) >= 0.8 || $reservedBytes > 0)) {
            return ManagedStorageUsageState::Warning;
        }

        return ManagedStorageUsageState::Healthy;
    }

    private function retentionState(
        int $purgeFailedCount,
        int $expiredCount,
        int $purgeQueuedCount,
        int $expiringCount,
    ): ManagedStorageRetentionState {
        if ($purgeFailedCount > 0) {
            return ManagedStorageRetentionState::PurgeFailed;
        }

        if ($expiredCount > 0) {
            return ManagedStorageRetentionState::Expired;
        }

        if ($purgeQueuedCount > 0) {
            return ManagedStorageRetentionState::PurgeQueued;
        }

        if ($expiringCount > 0) {
            return ManagedStorageRetentionState::Expiring;
        }

        return ManagedStorageRetentionState::Healthy;
    }

    private function activationState(
        bool $featureEnabled,
        string $acceptanceStatus,
        bool $targetReady,
        bool $active,
        string $usageState,
    ): string {
        if (! $featureEnabled) {
            return 'plan_locked';
        }

        if ($acceptanceStatus !== 'accepted' && $acceptanceStatus !== 'not_required') {
            return 'pending_legal';
        }

        if (! $targetReady) {
            return 'awaiting_target';
        }

        if ($usageState === ManagedStorageUsageState::Exhausted->value) {
            return 'quota_blocked';
        }

        return $active ? 'active' : 'ready';
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeArtifact(BackupArtifact $artifact): array
    {
        $workspace = $artifact->workspace;
        $plan = $workspace?->currentSubscription?->plan;

        return [
            'id' => $artifact->public_id,
            'name' => $artifact->name,
            'workspace' => $workspace === null ? null : [
                'id' => $workspace->getKey(),
                'name' => $workspace->name,
                'slug' => $workspace->slug,
            ],
            'plan' => $plan === null ? null : [
                'code' => $plan->code,
                'name' => $plan->name,
            ],
            'policy' => $artifact->policy === null ? null : [
                'id' => $artifact->policy->getKey(),
                'name' => $artifact->policy->name,
            ],
            'agent' => $artifact->agent === null ? null : [
                'id' => $artifact->agent->public_id,
                'name' => $artifact->agent->name,
            ],
            'size_bytes' => (int) $artifact->size_bytes,
            'storage_path' => $artifact->storage_path,
            'retention_expires_at' => $artifact->retention_expires_at?->toIso8601String(),
            'uploaded_at' => $artifact->uploaded_at?->toIso8601String(),
            'deleted_at' => $artifact->deleted_at?->toIso8601String(),
            'purge' => [
                'status' => $artifact->purge_status?->value,
                'attempts' => (int) $artifact->purge_attempts,
                'scheduled_at' => $artifact->purge_scheduled_at?->toIso8601String(),
                'requested_at' => $artifact->purge_requested_at?->toIso8601String(),
                'purged_at' => $artifact->purged_at?->toIso8601String(),
                'last_error' => $artifact->purge_last_error,
                'deletion_reason' => $artifact->deletion_reason,
            ],
        ];
    }
}
