<?php

namespace App\Application\Subscriptions\Services;

use App\Application\Workspaces\Support\WorkspaceQueryGuard;
use App\Domain\Subscriptions\Enums\PlanFeatureKey;
use App\Domain\Subscriptions\Enums\PlanLimitKey;
use App\Domain\Subscriptions\Enums\WorkspaceSubscriptionStatus;
use App\Models\Plan;
use App\Models\Workspace;
use App\Models\WorkspaceSubscription;
use RuntimeException;

class WorkspacePlanResolver
{
    public function __construct(
        private readonly WorkspaceQueryGuard $workspaceQueryGuard,
    ) {}

    public function resolveSubscription(Workspace $workspace): ?WorkspaceSubscription
    {
        $this->workspaceQueryGuard->ensureWorkspace($workspace, 'workspace subscription resolution');
        $workspace->loadMissing('currentSubscription.plan');

        return $workspace->currentSubscription;
    }

    public function resolveSubscriptionStatus(Workspace $workspace): WorkspaceSubscriptionStatus
    {
        return $this->resolveSubscription($workspace)?->status ?? WorkspaceSubscriptionStatus::Active;
    }

    public function resolvePlan(Workspace $workspace): Plan
    {
        $subscription = $this->resolveSubscription($workspace);

        if ($subscription?->plan !== null) {
            return $subscription->plan;
        }

        $plan = Plan::query()
            ->where('code', (string) config('subscriptions.default_plan_code', Plan::CODE_FREE))
            ->where('is_active', true)
            ->first();

        if ($plan === null) {
            throw new RuntimeException('The default workspace plan is not configured.');
        }

        return $plan;
    }

    public function resolveLimit(Plan $plan, PlanLimitKey $metric): ?int
    {
        $limits = $this->normalizedLimits($plan);

        if (! array_key_exists($metric->value, $limits)) {
            return null;
        }

        $value = $limits[$metric->value];

        if ($value === null || $value === '') {
            return null;
        }

        return max(0, (int) $value);
    }

    public function resolveFeature(Plan $plan, PlanFeatureKey $feature): bool
    {
        $features = $this->normalizedFeatures($plan);

        return (bool) ($features[$feature->value] ?? false);
    }

    /**
     * @return array<string, int|string|null>
     */
    public function normalizedLimits(Plan $plan): array
    {
        $configuredLimits = config(sprintf('subscriptions.plans.%s.limits', $plan->code), []);
        $persistedLimits = is_array($plan->limits) ? $plan->limits : [];
        $limits = array_merge($configuredLimits, $persistedLimits);

        foreach (PlanLimitKey::cases() as $metric) {
            if (array_key_exists($metric->value, $limits)) {
                continue;
            }

            foreach ($metric->legacyKeys() as $legacyKey) {
                if (array_key_exists($legacyKey, $limits)) {
                    $limits[$metric->value] = $limits[$legacyKey];
                    break;
                }
            }
        }

        return $limits;
    }

    /**
     * @return array<string, bool>
     */
    public function normalizedFeatures(Plan $plan): array
    {
        $configuredFeatures = config(sprintf('subscriptions.plans.%s.features', $plan->code), []);
        $persistedFeatures = is_array($plan->features) ? $plan->features : [];
        $features = array_merge($configuredFeatures, $persistedFeatures);

        $normalized = [];

        foreach (PlanFeatureKey::cases() as $feature) {
            $normalized[$feature->value] = (bool) ($features[$feature->value] ?? false);
        }

        return $normalized;
    }
}
