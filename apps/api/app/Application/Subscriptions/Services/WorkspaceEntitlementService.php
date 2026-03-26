<?php

namespace App\Application\Subscriptions\Services;

use App\Application\StorageAccounting\Services\StorageAccountingService;
use App\Application\StorageTargets\Support\PlatformManagedStorageService;
use App\Application\Subscriptions\Exceptions\WorkspaceFeatureConsentRequiredException;
use App\Application\Subscriptions\Exceptions\WorkspaceFeatureUnavailableException;
use App\Application\Subscriptions\Exceptions\WorkspaceLimitExceededException;
use App\Domain\StorageAccounting\Enums\StorageMode;
use App\Domain\StorageTargets\Enums\StorageTargetSource;
use App\Domain\Subscriptions\Enums\PlanFeatureKey;
use App\Domain\Subscriptions\Enums\PlanLimitKey;
use App\Models\Plan;
use App\Models\Workspace;
use App\Models\WorkspaceFeatureConsent;
use Symfony\Component\HttpFoundation\Response;

class WorkspaceEntitlementService
{
    private const BYTES_PER_GIGABYTE = 1024 * 1024 * 1024;

    public function __construct(
        private readonly WorkspacePlanResolver $planResolver,
        private readonly WorkspaceUsageService $usageService,
        private readonly StorageAccountingService $storageAccounting,
        private readonly PlatformManagedStorageService $platformManagedStorage,
    ) {}

    public function lockWorkspace(Workspace $workspace): Workspace
    {
        return Workspace::query()
            ->whereKey($workspace->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    public function plan(Workspace $workspace): Plan
    {
        return $this->planResolver->resolvePlan($workspace);
    }

    public function featureEnabled(Workspace $workspace, PlanFeatureKey $feature): bool
    {
        return $this->planResolver->resolveFeature($this->plan($workspace), $feature);
    }

    public function ensureFeatureEnabled(Workspace $workspace, PlanFeatureKey $feature): void
    {
        $plan = $this->plan($workspace);

        if ($this->planResolver->resolveFeature($plan, $feature)) {
            return;
        }

        throw new WorkspaceFeatureUnavailableException(
            feature: $feature,
            planCode: $plan->code,
        );
    }

    public function ensureManagedStorageFeatureAvailable(Workspace $workspace): void
    {
        $this->ensureFeatureEnabled($workspace, PlanFeatureKey::ManagedStorageEnabled);

        if ($this->platformManagedStorage->isConfigured()) {
            return;
        }

        throw new WorkspaceFeatureUnavailableException(
            feature: PlanFeatureKey::ManagedStorageEnabled,
            planCode: $this->plan($workspace)->code,
            reason: 'service_not_configured',
            upgradeRequired: false,
            status: Response::HTTP_SERVICE_UNAVAILABLE,
        );
    }

    public function ensureManagedStorageReady(Workspace $workspace): void
    {
        $this->ensureManagedStorageFeatureAvailable($workspace);

        $consent = $this->managedStorageConsent($workspace);
        $termsVersion = $this->platformManagedStorage->termsVersion();

        if ($consent?->feature_version === $termsVersion) {
            return;
        }

        throw new WorkspaceFeatureConsentRequiredException(
            feature: PlanFeatureKey::ManagedStorageEnabled,
            planCode: $this->plan($workspace)->code,
            featureVersion: $termsVersion,
            documentUri: $this->platformManagedStorage->termsDocumentUri(),
        );
    }

    public function resolveLimit(Workspace $workspace, PlanLimitKey $metric): ?int
    {
        return $this->planResolver->resolveLimit($this->plan($workspace), $metric);
    }

    /**
     * @param  array<string, int|string|null>  $options
     */
    public function usage(Workspace $workspace, PlanLimitKey $metric, array $options = []): int
    {
        return $this->usageService->usageForMetric($workspace, $metric, $options);
    }

    public function assertWithinLimit(
        Workspace $workspace,
        PlanLimitKey $metric,
        int $current,
        int $requested,
        ?string $field = null,
        ?Plan $planOverride = null,
    ): void {
        $plan = $planOverride ?? $this->plan($workspace);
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

    public function ensureManagedStorageQuotaAvailable(Workspace $workspace, int $requestedBytes, int $currentBytes): void
    {
        $plan = $this->plan($workspace);
        $limitGb = $this->planResolver->resolveLimit($plan, PlanLimitKey::ManagedStorageQuotaGb);
        $limitBytes = $this->managedStorageQuotaBytes($workspace, $plan);

        if ($limitBytes === null) {
            return;
        }

        if ($requestedBytes <= $limitBytes) {
            return;
        }

        throw new WorkspaceLimitExceededException(
            metric: PlanLimitKey::ManagedStorageQuotaGb,
            limit: (int) ($limitBytes / self::BYTES_PER_GIGABYTE),
            current: $this->gigabytesForMeta($currentBytes),
            requested: $this->gigabytesForMeta($requestedBytes),
            planCode: $plan->code,
            field: 'managed_storage',
            message: sprintf(
                'The %s plan includes %d GB of platform-managed storage. This workspace already uses %s and the requested artifact would exceed that quota.',
                ucfirst($plan->code),
                $limitGb,
                $this->humanBytes($currentBytes),
            ),
            extraMeta: [
                'current_bytes' => $currentBytes,
                'requested_bytes' => $requestedBytes,
                'limit_bytes' => $limitBytes,
                'storage_source' => StorageTargetSource::PlatformManaged->value,
                'storage_mode' => StorageMode::PlatformManaged->value,
            ],
        );
    }

    public function managedStorageConsent(Workspace $workspace): ?WorkspaceFeatureConsent
    {
        return $workspace->featureConsents()
            ->with('acceptedBy')
            ->where('feature_key', PlanFeatureKey::ManagedStorageEnabled->value)
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function managedStorageSummary(Workspace $workspace): array
    {
        $plan = $this->plan($workspace);
        $available = $this->planResolver->resolveFeature($plan, PlanFeatureKey::ManagedStorageEnabled);
        $configured = $this->platformManagedStorage->isConfigured();
        $consent = $this->managedStorageConsent($workspace);
        $quotaGb = $this->planResolver->resolveLimit($plan, PlanLimitKey::ManagedStorageQuotaGb);
        $quotaBytes = $quotaGb !== null ? $quotaGb * self::BYTES_PER_GIGABYTE : null;
        $usageSummary = $this->storageAccounting->usageSummary($workspace, StorageMode::PlatformManaged);
        $usageBytes = (int) $usageSummary['used_bytes'];
        $remainingBytes = $quotaBytes !== null ? max($quotaBytes - $usageBytes, 0) : null;
        $retentionLimitDays = $this->planResolver->resolveLimit($plan, PlanLimitKey::ArtifactRetentionDays);
        $target = $workspace->storageTargets()
            ->where('source', StorageTargetSource::PlatformManaged->value)
            ->latest('id')
            ->first();
        $accepted = $consent?->feature_version === $this->platformManagedStorage->termsVersion();

        return [
            'available' => $available,
            'configured' => $configured,
            'ready' => $available && $configured && $accepted,
            'quota_gb' => $quotaGb,
            'quota_bytes' => $quotaBytes,
            'usage_bytes' => $usageBytes,
            'remaining_bytes' => $remainingBytes,
            'artifact_count' => (int) $usageSummary['artifact_count'],
            'deleted_bytes' => (int) $usageSummary['deleted_bytes'],
            'deleted_artifact_count' => (int) $usageSummary['deleted_artifact_count'],
            'storage_mode' => $usageSummary['storage_mode'],
            'last_recalculated_at' => $usageSummary['last_recalculated_at'],
            'usage_percentage' => $quotaBytes !== null && $quotaBytes > 0
                ? min((int) round(($usageBytes / $quotaBytes) * 100), 100)
                : null,
            'retention_limit_days' => $retentionLimitDays,
            'requires_terms_acceptance' => $available && $configured && ! $accepted,
            'terms' => [
                'version' => $this->platformManagedStorage->termsVersion(),
                'document_uri' => $this->platformManagedStorage->termsDocumentUri(),
                'accepted' => $accepted,
                'accepted_version' => $consent?->feature_version,
                'accepted_at' => $consent?->accepted_at?->toIso8601String(),
                'accepted_by' => $consent?->acceptedBy === null ? null : [
                    'id' => $consent->acceptedBy->getKey(),
                    'name' => $consent->acceptedBy->name,
                    'email' => $consent->acceptedBy->email,
                ],
            ],
            'target' => $target === null ? null : [
                'id' => $target->getKey(),
                'name' => $target->name,
                'provider' => $target->provider->value,
                'bucket' => $target->bucket,
                'region' => $target->region,
                'endpoint' => $target->endpoint,
                'prefix' => $target->prefix,
                'source' => $target->source->value,
            ],
        ];
    }

    public function managedStorageQuotaBytes(Workspace $workspace, ?Plan $planOverride = null): ?int
    {
        $plan = $planOverride ?? $this->plan($workspace);
        $limitGb = $this->planResolver->resolveLimit($plan, PlanLimitKey::ManagedStorageQuotaGb);

        return $limitGb !== null ? $limitGb * self::BYTES_PER_GIGABYTE : null;
    }

    private function gigabytesForMeta(int $bytes): int
    {
        return (int) ceil($bytes / self::BYTES_PER_GIGABYTE);
    }

    private function humanBytes(int $bytes): string
    {
        $gigabytes = $bytes / self::BYTES_PER_GIGABYTE;

        return number_format($gigabytes, 2).' GB';
    }
}
