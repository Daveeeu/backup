<?php

namespace App\Application\Subscriptions\Services;

use App\Domain\Subscriptions\Enums\PlanLimitKey;
use App\Models\Plan;
use App\Models\Workspace;
use App\Models\WorkspaceSubscription;
use RuntimeException;

class WorkspacePlanResolver
{
    public function resolveSubscription(Workspace $workspace): ?WorkspaceSubscription
    {
        $workspace->loadMissing('currentSubscription.plan');

        return $workspace->currentSubscription;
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
}
