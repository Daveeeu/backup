<?php

namespace App\Application\Subscriptions\Services;

use App\Application\Legal\Services\WorkspaceLegalDocumentService;
use App\Application\StorageAccounting\Services\StorageAccountingService;
use App\Application\StorageTargets\Support\PlatformManagedStorageService;
use App\Application\Subscriptions\Exceptions\WorkspaceFeatureConsentRequiredException;
use App\Application\Subscriptions\Exceptions\WorkspaceFeatureUnavailableException;
use App\Application\Subscriptions\Exceptions\WorkspaceLimitExceededException;
use App\Domain\Legal\Enums\LegalDocumentCode;
use App\Domain\StorageAccounting\Enums\StorageMode;
use App\Domain\StorageTargets\Enums\StorageTargetSource;
use App\Domain\Subscriptions\Enums\PlanFeatureKey;
use App\Domain\Subscriptions\Enums\PlanLimitKey;
use App\Domain\Subscriptions\Enums\WorkspaceSubscriptionStatus;
use App\Models\Plan;
use App\Models\Workspace;
use Symfony\Component\HttpFoundation\Response;

class WorkspaceEntitlementService
{
    private const BYTES_PER_GIGABYTE = 1024 * 1024 * 1024;

    public function __construct(
        private readonly WorkspacePlanResolver $planResolver,
        private readonly WorkspaceUsageService $usageService,
        private readonly WorkspaceLegalDocumentService $workspaceLegalDocuments,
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

    public function subscriptionStatus(Workspace $workspace): WorkspaceSubscriptionStatus
    {
        return $this->planResolver->resolveSubscriptionStatus($workspace);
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

        $subscriptionStatus = $this->subscriptionStatus($workspace);

        if (! $subscriptionStatus->allowsManagedStorageWrites()) {
            throw new WorkspaceFeatureUnavailableException(
                feature: PlanFeatureKey::ManagedStorageEnabled,
                planCode: $this->plan($workspace)->code,
                reason: $subscriptionStatus->managedStorageBlockedReason() ?? 'subscription_inactive',
                upgradeRequired: false,
                extraMeta: [
                    'subscription_status' => $subscriptionStatus->value,
                    'degradation_mode' => $subscriptionStatus->managedStorageDegradationMode(),
                    'allows_existing_artifacts' => true,
                    'allows_new_backups' => false,
                ],
                message: $this->managedStorageSubscriptionStatusMessage($subscriptionStatus),
            );
        }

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

        $legalStatus = $this->workspaceLegalDocuments->acceptanceStatus(
            $workspace,
            PlanFeatureKey::ManagedStorageEnabled,
            includeBodies: false,
        );

        if (($legalStatus['required_document_count'] ?? 0) === 0) {
            throw new WorkspaceFeatureUnavailableException(
                feature: PlanFeatureKey::ManagedStorageEnabled,
                planCode: $this->plan($workspace)->code,
                reason: 'legal_documents_not_published',
                upgradeRequired: false,
                status: Response::HTTP_SERVICE_UNAVAILABLE,
                message: 'Managed storage legal documents are not published for this environment.',
            );
        }

        if (($legalStatus['all_required_accepted'] ?? false) === true) {
            return;
        }

        $primaryDocument = $this->workspaceLegalDocuments->primaryDocumentForFeature(
            $workspace,
            PlanFeatureKey::ManagedStorageEnabled,
        );

        throw new WorkspaceFeatureConsentRequiredException(
            feature: PlanFeatureKey::ManagedStorageEnabled,
            planCode: $this->plan($workspace)->code,
            featureVersion: (string) data_get($primaryDocument, 'current_version.version', 'current'),
            documentUri: null,
            requiredDocuments: $legalStatus['documents'] ?? [],
            missingDocumentCodes: $legalStatus['missing_document_codes'] ?? [],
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

    /**
     * @param  array<string, mixed>  $extraMeta
     */
    public function ensureManagedStorageQuotaAvailable(
        Workspace $workspace,
        int $requestedBytes,
        int $currentBytes,
        array $extraMeta = [],
    ): void {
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
                'The %s plan includes %d GB of platform-managed storage. This workspace already commits %s and the requested backup would exceed that quota.',
                ucfirst($plan->code),
                $limitGb,
                $this->humanBytes($currentBytes),
            ),
            extraMeta: array_merge([
                'current_bytes' => $currentBytes,
                'requested_bytes' => $requestedBytes,
                'limit_bytes' => $limitBytes,
                'storage_source' => StorageTargetSource::PlatformManaged->value,
                'storage_mode' => StorageMode::PlatformManaged->value,
            ], $extraMeta),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function managedStorageSummary(Workspace $workspace): array
    {
        $plan = $this->plan($workspace);
        $planFeatureEnabled = $this->planResolver->resolveFeature($plan, PlanFeatureKey::ManagedStorageEnabled);
        $subscriptionStatus = $this->subscriptionStatus($workspace);
        $subscriptionAllowsWrites = $subscriptionStatus->allowsManagedStorageWrites();
        $configured = $this->platformManagedStorage->isConfigured();
        $legalStatus = $this->workspaceLegalDocuments->acceptanceStatus(
            $workspace,
            PlanFeatureKey::ManagedStorageEnabled,
            includeBodies: false,
        );
        $primaryDocument = $this->workspaceLegalDocuments->primaryDocumentForFeature(
            $workspace,
            PlanFeatureKey::ManagedStorageEnabled,
            LegalDocumentCode::ManagedStorageTerms,
        );
        $quotaGb = $this->planResolver->resolveLimit($plan, PlanLimitKey::ManagedStorageQuotaGb);
        $quotaBytes = $quotaGb !== null ? $quotaGb * self::BYTES_PER_GIGABYTE : null;
        $usageSummary = $this->storageAccounting->usageSummary($workspace, StorageMode::PlatformManaged);
        $usageBytes = (int) $usageSummary['used_bytes'];
        $reservedBytes = (int) ($usageSummary['reserved_bytes'] ?? 0);
        $consumedBytes = (int) ($usageSummary['consumed_bytes'] ?? ($usageBytes + $reservedBytes));
        $remainingBytes = $quotaBytes !== null ? max($quotaBytes - $consumedBytes, 0) : null;
        $retentionLimitDays = $this->planResolver->resolveLimit($plan, PlanLimitKey::ArtifactRetentionDays);
        $target = $workspace->storageTargets()
            ->where('source', StorageTargetSource::PlatformManaged->value)
            ->latest('id')
            ->first();
        $accepted = (bool) ($legalStatus['all_required_accepted'] ?? false);
        $primaryAcceptance = data_get($primaryDocument, 'acceptance');
        $available = $planFeatureEnabled && $subscriptionAllowsWrites;
        $degraded = $planFeatureEnabled && ! $subscriptionAllowsWrites;

        return [
            'plan_feature_enabled' => $planFeatureEnabled,
            'subscription_status' => $subscriptionStatus->value,
            'subscription_status_label' => $subscriptionStatus->label(),
            'subscription_allows_writes' => $subscriptionAllowsWrites,
            'available' => $available,
            'configured' => $configured,
            'ready' => $available && $configured && $accepted && ($legalStatus['required_document_count'] ?? 0) > 0,
            'quota_gb' => $quotaGb,
            'quota_bytes' => $quotaBytes,
            'usage_bytes' => $usageBytes,
            'reserved_bytes' => $reservedBytes,
            'consumed_bytes' => $consumedBytes,
            'remaining_bytes' => $remainingBytes,
            'artifact_count' => (int) $usageSummary['artifact_count'],
            'reserved_artifact_count' => (int) ($usageSummary['reserved_artifact_count'] ?? 0),
            'deleted_bytes' => (int) $usageSummary['deleted_bytes'],
            'deleted_artifact_count' => (int) $usageSummary['deleted_artifact_count'],
            'storage_mode' => $usageSummary['storage_mode'],
            'last_recalculated_at' => $usageSummary['last_recalculated_at'],
            'usage_percentage' => $quotaBytes !== null && $quotaBytes > 0
                ? min((int) round(($consumedBytes / $quotaBytes) * 100), 100)
                : null,
            'retention_limit_days' => $retentionLimitDays,
            'requires_terms_acceptance' => $available && $configured && ! $accepted,
            'degradation' => [
                'active' => $degraded,
                'mode' => $degraded ? $subscriptionStatus->managedStorageDegradationMode() : 'none',
                'reason' => $degraded ? $subscriptionStatus->managedStorageBlockedReason() : null,
                'allows_existing_artifacts' => $degraded,
                'allows_new_backups' => $available,
                'status_label' => $subscriptionStatus->label(),
                'summary' => $degraded
                    ? 'Existing platform-managed artifacts stay listed, restorable, and subject to retention or purge, but new managed backups are blocked until the subscription returns to an active state.'
                    : null,
            ],
            'legal' => $legalStatus,
            'terms' => [
                'version' => data_get($primaryDocument, 'current_version.version'),
                'title' => data_get($primaryDocument, 'current_version.title'),
                'document_uri' => null,
                'accepted' => $accepted,
                'accepted_version' => data_get($primaryAcceptance, 'accepted_version'),
                'accepted_at' => data_get($primaryAcceptance, 'accepted_at'),
                'accepted_by' => data_get($primaryAcceptance, 'accepted_by'),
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

    private function managedStorageSubscriptionStatusMessage(WorkspaceSubscriptionStatus $status): string
    {
        return match ($status) {
            WorkspaceSubscriptionStatus::PastDue => 'Platform-managed storage is paused while the workspace subscription is past due. Existing artifacts remain available until retention or manual purge, but new managed backups are blocked.',
            WorkspaceSubscriptionStatus::Canceled => 'Platform-managed storage is paused because the workspace subscription is canceled. Existing artifacts remain available until retention or manual purge, but new managed backups are blocked.',
            WorkspaceSubscriptionStatus::Expired => 'Platform-managed storage is paused because the workspace subscription expired. Existing artifacts remain available until retention or manual purge, but new managed backups are blocked.',
            default => 'Platform-managed storage is not available for the current workspace subscription state.',
        };
    }
}
