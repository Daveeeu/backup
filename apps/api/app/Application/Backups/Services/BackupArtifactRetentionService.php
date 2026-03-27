<?php

namespace App\Application\Backups\Services;

use App\Application\Subscriptions\Services\WorkspaceEntitlementService;
use App\Application\Workspaces\Support\WorkspaceQueryGuard;
use App\Domain\Backups\Enums\BackupArtifactPurgeStatus;
use App\Domain\Subscriptions\Enums\PlanLimitKey;
use App\Models\BackupArtifact;
use App\Models\BackupJob;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class BackupArtifactRetentionService
{
    public function __construct(
        private readonly WorkspaceEntitlementService $entitlements,
        private readonly WorkspaceQueryGuard $workspaceQueryGuard,
    ) {}

    /**
     * @return array{retention_days: int, retention_expires_at: CarbonImmutable, purge_scheduled_at: CarbonImmutable, purge_status: BackupArtifactPurgeStatus}
     */
    public function lifecycleForJob(BackupJob $job, CarbonInterface $uploadedAt): array
    {
        $retentionDays = $this->retentionDaysForJob($job);
        $retentionExpiresAt = CarbonImmutable::instance($uploadedAt)->addDays($retentionDays);

        return [
            'retention_days' => $retentionDays,
            'retention_expires_at' => $retentionExpiresAt,
            'purge_scheduled_at' => $retentionExpiresAt,
            'purge_status' => BackupArtifactPurgeStatus::Active,
        ];
    }

    public function retentionDaysForJob(BackupJob $job): int
    {
        return max((int) data_get($job->payload, 'policy.retention_days', 1), 1);
    }

    /**
     * @return array<string, mixed>
     */
    public function retentionSummary(Workspace $workspace, int $windowDays = 7): array
    {
        $this->workspaceQueryGuard->ensureWorkspace($workspace, 'backup retention summary query');
        $windowDays = max($windowDays, 1);
        $windowEnd = now()->addDays($windowDays);
        $baseQuery = $workspace->backupArtifacts()->withTrashed();
        $activeQuery = (clone $baseQuery)->whereNull('deleted_at');

        return [
            'workspace_id' => $workspace->getKey(),
            'plan_retention_limit_days' => $this->entitlements->resolveLimit($workspace, PlanLimitKey::ArtifactRetentionDays),
            'window_days' => $windowDays,
            'active_artifact_count' => (int) (clone $activeQuery)->count(),
            'expired_artifact_count' => (int) (clone $activeQuery)
                ->whereNotNull('retention_expires_at')
                ->where('retention_expires_at', '<=', now())
                ->count(),
            'expiring_within_window_count' => (int) (clone $activeQuery)
                ->whereNotNull('retention_expires_at')
                ->whereBetween('retention_expires_at', [now(), $windowEnd])
                ->count(),
            'purge_queued_count' => (int) (clone $activeQuery)
                ->where('purge_status', BackupArtifactPurgeStatus::Queued->value)
                ->count(),
            'purge_failed_count' => (int) (clone $activeQuery)
                ->where('purge_status', BackupArtifactPurgeStatus::Failed->value)
                ->count(),
            'purged_artifact_count' => (int) (clone $baseQuery)
                ->where('purge_status', BackupArtifactPurgeStatus::Purged->value)
                ->count(),
            'earliest_expiring_at' => (clone $activeQuery)
                ->whereNotNull('retention_expires_at')
                ->min('retention_expires_at'),
        ];
    }

    /**
     * @return Collection<int, BackupArtifact>
     */
    public function expiringArtifacts(Workspace $workspace, int $windowDays = 7, int $limit = 20, bool $includeExpired = true): Collection
    {
        $this->workspaceQueryGuard->ensureWorkspace($workspace, 'expiring backup artifact query');
        $windowDays = max($windowDays, 1);
        $limit = min(max($limit, 1), 100);
        $query = $workspace->backupArtifacts()
            ->with(['job', 'policy', 'agent'])
            ->whereNotNull('retention_expires_at')
            ->whereNull('deleted_at')
            ->orderBy('retention_expires_at')
            ->orderBy('id');

        if ($includeExpired) {
            $query->where('retention_expires_at', '<=', now()->addDays($windowDays));
        } else {
            $query->whereBetween('retention_expires_at', [now(), now()->addDays($windowDays)]);
        }

        return $query->limit($limit)->get();
    }

    /**
     * @return Collection<int, BackupArtifact>
     */
    public function purgeHistory(Workspace $workspace, int $limit = 30, ?BackupArtifactPurgeStatus $status = null): Collection
    {
        $this->workspaceQueryGuard->ensureWorkspace($workspace, 'backup purge history query');
        $limit = min(max($limit, 1), 100);

        $query = BackupArtifact::withTrashed()
            ->forWorkspace($workspace->getKey())
            ->with(['job', 'policy', 'agent'])
            ->where(function (Builder $builder): void {
                $builder
                    ->whereNotNull('purge_requested_at')
                    ->orWhereNotNull('purged_at')
                    ->orWhere('purge_status', BackupArtifactPurgeStatus::Failed->value);
            });

        if ($status !== null) {
            $query->where('purge_status', $status->value);
        }

        return $query
            ->orderByRaw('COALESCE(purged_at, purge_requested_at, updated_at) DESC')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }
}
