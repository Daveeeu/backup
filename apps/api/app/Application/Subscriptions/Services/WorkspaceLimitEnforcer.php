<?php

namespace App\Application\Subscriptions\Services;

use App\Application\Subscriptions\Exceptions\WorkspaceLimitExceededException;
use App\Domain\Subscriptions\Enums\PlanLimitKey;
use App\Models\BackupPolicy;
use App\Models\Plan;
use App\Models\Workspace;

class WorkspaceLimitEnforcer
{
    public function __construct(
        private readonly WorkspacePlanResolver $planResolver,
        private readonly WorkspaceUsageService $usageService,
    ) {}

    public function ensureAgentSlotAvailable(Workspace $workspace): void
    {
        $workspace = $this->lockWorkspace($workspace);
        $current = $this->usageService->usageForMetric($workspace, PlanLimitKey::Agents);

        $this->assertWithinLimit($workspace, PlanLimitKey::Agents, $current, $current + 1);
    }

    public function ensureDatabaseConnectionSlotAvailable(Workspace $workspace): void
    {
        $workspace = $this->lockWorkspace($workspace);
        $current = $this->usageService->usageForMetric($workspace, PlanLimitKey::DatabaseConnections);

        $this->assertWithinLimit($workspace, PlanLimitKey::DatabaseConnections, $current, $current + 1);
    }

    public function ensureStorageTargetSlotAvailable(Workspace $workspace): void
    {
        $workspace = $this->lockWorkspace($workspace);
        $current = $this->usageService->usageForMetric($workspace, PlanLimitKey::StorageTargets);

        $this->assertWithinLimit($workspace, PlanLimitKey::StorageTargets, $current, $current + 1);
    }

    public function ensureActiveBackupPolicySlotAvailable(
        Workspace $workspace,
        bool $willBeActive,
        ?BackupPolicy $backupPolicy = null,
    ): void {
        $workspace = $this->lockWorkspace($workspace);
        $current = $this->usageService->usageForMetric($workspace, PlanLimitKey::ActiveBackupPolicies, [
            'except_backup_policy_id' => $backupPolicy?->getKey(),
        ]);
        $requested = $current + ($willBeActive ? 1 : 0);

        $this->assertWithinLimit(
            workspace: $workspace,
            metric: PlanLimitKey::ActiveBackupPolicies,
            current: $current,
            requested: $requested,
            field: 'is_active',
        );
    }

    public function ensureArtifactRetentionWithinLimit(Workspace $workspace, int $retentionDays): void
    {
        $plan = $this->planResolver->resolvePlan($workspace);
        $current = $this->usageService->usageForMetric($workspace, PlanLimitKey::ArtifactRetentionDays);

        $this->assertWithinLimit(
            workspace: $workspace,
            metric: PlanLimitKey::ArtifactRetentionDays,
            current: $current,
            requested: $retentionDays,
            field: 'retention_days',
            planOverride: $plan,
        );
    }

    private function lockWorkspace(Workspace $workspace): Workspace
    {
        return Workspace::query()
            ->whereKey($workspace->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function assertWithinLimit(
        Workspace $workspace,
        PlanLimitKey $metric,
        int $current,
        int $requested,
        ?string $field = null,
        ?Plan $planOverride = null,
    ): void {
        $plan = $planOverride ?? $this->planResolver->resolvePlan($workspace);
        $limit = $this->planResolver->resolveLimit($plan, $metric);

        if ($limit === null || $requested <= $limit) {
            return;
        }

        throw new WorkspaceLimitExceededException(
            metric: $metric,
            limit: $limit,
            current: $current,
            requested: $requested,
            planCode: $plan->code,
            field: $field,
        );
    }
}
