<?php

namespace App\Application\Subscriptions\Services;

use App\Domain\Subscriptions\Enums\PlanLimitKey;
use App\Models\Workspace;

class WorkspaceSubscriptionSummaryService
{
    public function __construct(
        private readonly WorkspacePlanResolver $planResolver,
        private readonly WorkspaceUsageService $usageService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function __invoke(Workspace $workspace): array
    {
        $subscription = $this->planResolver->resolveSubscription($workspace);
        $plan = $this->planResolver->resolvePlan($workspace);
        $usageSnapshot = $this->usageService->snapshot($workspace);
        $metrics = [];
        $reachedMetrics = [];

        foreach (PlanLimitKey::cases() as $metric) {
            $current = $usageSnapshot[$metric->value] ?? 0;
            $limit = $this->planResolver->resolveLimit($plan, $metric);
            $reached = $limit !== null && $current >= $limit;

            if ($reached) {
                $reachedMetrics[] = $metric->value;
            }

            $metrics[] = [
                'key' => $metric->value,
                'label' => $metric->label(),
                'description' => $metric->description(),
                'unit' => $metric->unit(),
                'current' => $current,
                'limit' => $limit,
                'remaining' => $limit !== null ? max($limit - $current, 0) : null,
                'reached' => $reached,
                'utilization_percentage' => $limit !== null && $limit > 0
                    ? min((int) round(($current / $limit) * 100), 100)
                    : null,
            ];
        }

        return [
            'workspace_id' => $workspace->getKey(),
            'plan' => [
                'code' => $plan->code,
                'name' => $plan->name,
                'description' => $plan->description,
                'currency' => $plan->currency,
                'price_monthly_amount' => $plan->price_monthly_amount,
                'is_free' => (int) $plan->price_monthly_amount === 0,
                'limits' => $this->planResolver->normalizedLimits($plan),
            ],
            'subscription' => [
                'status' => $subscription?->status?->value ?? 'active',
                'current_period_start' => $subscription?->current_period_start?->toIso8601String(),
                'current_period_end' => $subscription?->current_period_end?->toIso8601String(),
                'trial_ends_at' => $subscription?->trial_ends_at?->toIso8601String(),
            ],
            'usage' => $metrics,
            'limit_state' => [
                'has_reached_limit' => $reachedMetrics !== [],
                'reached_metrics' => $reachedMetrics,
            ],
            'upgrade' => config(sprintf('subscriptions.plans.%s.upgrade', $plan->code), [
                'billing_enabled' => false,
                'title' => 'Need more backup capacity?',
                'description' => 'Upgrade flows are not enabled yet.',
                'cta_label' => 'Upgrade coming soon',
            ]),
        ];
    }
}
