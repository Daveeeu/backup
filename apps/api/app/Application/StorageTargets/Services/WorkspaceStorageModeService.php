<?php

namespace App\Application\StorageTargets\Services;

use App\Application\Subscriptions\Services\WorkspaceEntitlementService;
use App\Domain\StorageAccounting\Enums\StorageMode;
use App\Domain\StorageTargets\Enums\StorageTargetSource;
use App\Models\StorageTarget;
use App\Models\Workspace;
use Illuminate\Validation\ValidationException;

class WorkspaceStorageModeService
{
    public function __construct(
        private readonly WorkspaceEntitlementService $entitlements,
    ) {}

    public function defaultStorageMode(Workspace $workspace): StorageMode
    {
        $value = data_get($workspace->settings ?? [], 'default_storage_mode');

        return StorageMode::tryFrom((string) $value) ?? StorageMode::CustomerManaged;
    }

    /**
     * @return array<string, mixed>
     */
    public function availability(Workspace $workspace): array
    {
        $customerTargets = $workspace->storageTargets()
            ->where('source', StorageTargetSource::UserProvided->value)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        $defaultCustomerTarget = $customerTargets->firstWhere('is_default', true) ?? $customerTargets->first();
        $managedStorage = $this->entitlements->managedStorageSummary($workspace);

        return [
            'default_storage_mode' => $this->defaultStorageMode($workspace)->value,
            'modes' => [
                StorageMode::CustomerManaged->value => [
                    'mode' => StorageMode::CustomerManaged->value,
                    'label' => 'Customer-managed storage',
                    'description' => 'Backup artifacts stay in object storage owned and configured by the workspace.',
                    'available' => true,
                    'eligible' => true,
                    'ready' => $customerTargets->isNotEmpty(),
                    'blocked_reason' => $customerTargets->isEmpty()
                        ? 'missing_customer_storage_target'
                        : null,
                    'target_count' => $customerTargets->count(),
                    'default_target_id' => $defaultCustomerTarget?->getKey(),
                ],
                StorageMode::PlatformManaged->value => [
                    'mode' => StorageMode::PlatformManaged->value,
                    'label' => 'Platform-managed storage',
                    'description' => 'Backup artifacts land in the platform-managed object tier and count against workspace quota.',
                    'plan_feature_enabled' => (bool) ($managedStorage['plan_feature_enabled'] ?? false),
                    'available' => (bool) ($managedStorage['available'] ?? false),
                    'eligible' => (bool) ($managedStorage['ready'] ?? false),
                    'ready' => (bool) ($managedStorage['ready'] ?? false),
                    'configured' => (bool) ($managedStorage['configured'] ?? false),
                    'subscription_status' => $managedStorage['subscription_status'] ?? 'active',
                    'subscription_allows_writes' => (bool) ($managedStorage['subscription_allows_writes'] ?? true),
                    'requires_legal_acceptance' => (bool) ($managedStorage['requires_terms_acceptance'] ?? false),
                    'degradation' => $managedStorage['degradation'] ?? null,
                    'blocked_reason' => $this->platformManagedBlockedReason($managedStorage),
                    'quota_bytes' => $managedStorage['quota_bytes'] ?? null,
                    'usage_bytes' => (int) ($managedStorage['usage_bytes'] ?? 0),
                    'remaining_bytes' => $managedStorage['remaining_bytes'] ?? null,
                    'retention_limit_days' => $managedStorage['retention_limit_days'] ?? null,
                    'target_count' => $managedStorage['target'] === null ? 0 : 1,
                    'default_target_id' => data_get($managedStorage, 'target.id'),
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function managedStorageOnboardingState(Workspace $workspace): array
    {
        $managedStorage = $this->entitlements->managedStorageSummary($workspace);

        return [
            'default_storage_mode' => $this->defaultStorageMode($workspace)->value,
            'feature_enabled' => (bool) ($managedStorage['plan_feature_enabled'] ?? false),
            'plan_feature_enabled' => (bool) ($managedStorage['plan_feature_enabled'] ?? false),
            'available' => (bool) ($managedStorage['available'] ?? false)
                && (bool) ($managedStorage['configured'] ?? false),
            'configured' => (bool) ($managedStorage['configured'] ?? false),
            'subscription_status' => $managedStorage['subscription_status'] ?? 'active',
            'subscription_status_label' => $managedStorage['subscription_status_label'] ?? 'Active',
            'subscription_allows_writes' => (bool) ($managedStorage['subscription_allows_writes'] ?? true),
            'legal_accepted' => (bool) data_get($managedStorage, 'legal.all_required_accepted', false),
            'ready' => (bool) ($managedStorage['ready'] ?? false),
            'quota_gb' => $managedStorage['quota_gb'] ?? null,
            'quota_bytes' => $managedStorage['quota_bytes'] ?? null,
            'usage_bytes' => (int) ($managedStorage['usage_bytes'] ?? 0),
            'remaining_bytes' => $managedStorage['remaining_bytes'] ?? null,
            'usage_percentage' => $managedStorage['usage_percentage'] ?? null,
            'retention_limit_days' => $managedStorage['retention_limit_days'] ?? null,
            'requires_terms_acceptance' => (bool) ($managedStorage['requires_terms_acceptance'] ?? false),
            'blocked_reason' => $this->platformManagedBlockedReason($managedStorage),
            'degradation' => $managedStorage['degradation'] ?? [
                'active' => false,
                'mode' => 'none',
                'reason' => null,
                'allows_existing_artifacts' => false,
                'allows_new_backups' => true,
                'status_label' => $managedStorage['subscription_status_label'] ?? 'Active',
                'summary' => null,
            ],
            'legal' => $managedStorage['legal'] ?? [],
            'terms' => $managedStorage['terms'] ?? [],
            'target' => $managedStorage['target'] ?? null,
            'storage_notice' => [
                'title' => 'Backups stay on platform infrastructure',
                'summary' => 'Platform-managed storage keeps backup artifacts on the platform-managed object storage tier instead of a customer-owned bucket.',
            ],
            'deletion_notice' => [
                'title' => 'Retention and deletion stay enforced',
                'summary' => 'Artifacts past the configured retention window are scheduled for purge and quota is reclaimed once deletion completes.',
            ],
        ];
    }

    public function persistDefaultStorageMode(Workspace $workspace, StorageMode $storageMode): Workspace
    {
        $settings = is_array($workspace->settings) ? $workspace->settings : [];
        $settings['default_storage_mode'] = $storageMode->value;

        $workspace->forceFill([
            'settings' => $settings,
        ])->save();

        return $workspace->fresh(['currentSubscription.plan']) ?? $workspace;
    }

    public function ensureDefaultModeCanBeSelected(Workspace $workspace, StorageMode $storageMode): void
    {
        if ($storageMode === StorageMode::PlatformManaged) {
            $this->entitlements->ensureManagedStorageReady($workspace);
        }
    }

    public function validatePolicyStorageMode(
        Workspace $workspace,
        StorageTarget $storageTarget,
        ?StorageMode $requestedMode = null,
    ): StorageMode {
        $resolvedMode = StorageMode::fromStorageTargetSource($storageTarget->source);
        $requestedMode ??= $resolvedMode;

        if ($requestedMode !== $resolvedMode) {
            throw ValidationException::withMessages([
                'storage_mode' => ['Select a storage mode that matches the chosen storage target.'],
                'storage_target_id' => ['The selected storage target does not belong to the chosen storage mode.'],
            ]);
        }

        if ($requestedMode === StorageMode::PlatformManaged) {
            $this->entitlements->ensureManagedStorageReady($workspace);
        }

        return $requestedMode;
    }

    /**
     * @param  array<string, mixed>  $managedStorage
     */
    private function platformManagedBlockedReason(array $managedStorage): ?string
    {
        if (! ($managedStorage['plan_feature_enabled'] ?? false)) {
            return 'feature_unavailable';
        }

        if (! ($managedStorage['subscription_allows_writes'] ?? true)) {
            return data_get($managedStorage, 'degradation.reason', 'subscription_inactive');
        }

        if (! ($managedStorage['configured'] ?? false)) {
            return 'service_not_configured';
        }

        if ($managedStorage['requires_terms_acceptance'] ?? false) {
            return 'legal_acceptance_required';
        }

        return null;
    }
}
