import { Component, OnInit, computed, inject } from '@angular/core';
import { RouterLink } from '@angular/router';
import { AuthSessionService } from '../../../core/auth/auth-session.service';
import { runtimeConfig } from '../../../core/config/runtime-config';
import { WorkspaceUsageMetric } from '../../../core/resources/workspace-resources.models';
import { WorkspaceSubscriptionSummaryService } from '../../../core/subscription/workspace-subscription-summary.service';
import { UiButtonComponent } from '../../../shared/ui/button/ui-button.component';
import { UiPanelComponent } from '../../../shared/ui/panel/ui-panel.component';
import { UiSkeletonComponent } from '../../../shared/ui/skeleton/ui-skeleton.component';

type UsageCard = WorkspaceUsageMetric & {
  detail: string;
  state: 'healthy' | 'warning' | 'danger';
};

type OnboardingCheck = {
  label: string;
  detail: string;
  ready: boolean;
};

@Component({
  selector: 'app-dashboard-page',
  standalone: true,
  imports: [RouterLink, UiButtonComponent, UiPanelComponent, UiSkeletonComponent],
  templateUrl: './dashboard.page.html',
  styleUrl: './dashboard.page.scss',
})
export class DashboardPageComponent implements OnInit {
  private readonly auth = inject(AuthSessionService);
  private readonly subscriptionSummary = inject(WorkspaceSubscriptionSummaryService);

  protected readonly user = this.auth.user;
  protected readonly currentWorkspace = this.auth.currentWorkspace;
  protected readonly runtimeConfig = runtimeConfig;
  protected readonly summary = this.subscriptionSummary.summary;
  protected readonly loading = this.subscriptionSummary.loading;
  protected readonly summaryError = this.subscriptionSummary.error;
  protected readonly plan = this.subscriptionSummary.plan;
  protected readonly limitState = this.subscriptionSummary.limitState;
  protected readonly managedStorage = this.subscriptionSummary.managedStorage;
  protected readonly planPriceLabel = computed(() => this.formatPrice());
  protected readonly managedStorageUsageLabel = computed(() => {
    const managed = this.managedStorage();

    if (!managed?.quota_bytes) {
      return 'Managed storage is not allocated on this workspace.';
    }

    return `${this.formatBytes(managed.usage_bytes)} / ${this.formatBytes(managed.quota_bytes)}`;
  });
  protected readonly usageCards = computed<UsageCard[]>(() =>
    this.subscriptionSummary.usage().map((metric) => ({
      ...metric,
      detail: this.metricDetail(metric),
      state: metric.reached
        ? 'danger'
        : (metric.utilization_percentage ?? 0) >= 80
          ? 'warning'
          : 'healthy',
    })),
  );
  protected readonly onboardingChecks = computed<OnboardingCheck[]>(() => {
    const metrics = new Map(this.subscriptionSummary.usage().map((metric) => [metric.key, metric]));

    return [
      {
        label: 'Connect an outbound agent',
        detail: 'Agents keep the control plane closed to inbound production traffic.',
        ready: (metrics.get('agents')?.current ?? 0) > 0,
      },
      {
        label: 'Register a database source',
        detail: 'Workspace-scoped PostgreSQL or MySQL definitions are required for backups.',
        ready: (metrics.get('database_connections')?.current ?? 0) > 0,
      },
      {
        label: 'Attach artifact storage',
        detail:
          'Use either a customer-owned bucket or the platform-managed storage tier before dispatching backups.',
        ready:
          (metrics.get('storage_targets')?.current ?? 0) > 0 ||
          (this.managedStorage()?.ready ?? false),
      },
      {
        label: 'Activate a guarded backup policy',
        detail: 'Policies should stay intentional and capacity-aware before rollout.',
        ready: (metrics.get('active_backup_policies')?.current ?? 0) > 0,
      },
    ];
  });
  protected readonly reachedMetricLabels = computed(() =>
    this.usageCards()
      .filter((metric) => metric.reached)
      .map((metric) => metric.label),
  );
  protected readonly onboardingReadyCount = computed(
    () => this.onboardingChecks().filter((item) => item.ready).length,
  );
  protected readonly hasCompletedOnboarding = computed(
    () =>
      this.onboardingChecks().length > 0 &&
      this.onboardingReadyCount() === this.onboardingChecks().length,
  );

  async ngOnInit(): Promise<void> {
    await this.reloadSummary();
  }

  protected async reloadSummary(): Promise<void> {
    await this.subscriptionSummary.refresh();
  }

  protected usageValue(metric: UsageCard): string {
    return metric.limit === null ? `${metric.current}` : `${metric.current} / ${metric.limit}`;
  }

  private metricDetail(metric: WorkspaceUsageMetric): string {
    if (metric.limit === null) {
      return 'No enforced cap on the active plan.';
    }

    if (metric.reached) {
      return `Limit reached on the ${this.plan()?.name ?? 'current'} plan.`;
    }

    if (metric.remaining === 1) {
      return `1 ${metric.unit === 'days' ? 'day' : 'slot'} remaining before the free limit.`;
    }

    return `${metric.remaining ?? 0} ${metric.unit === 'days' ? 'days' : 'slots'} remaining before the free limit.`;
  }

  protected formatBytes(value: number): string {
    if (value >= 1024 * 1024 * 1024) {
      return `${(value / (1024 * 1024 * 1024)).toFixed(1)} GB`;
    }

    if (value >= 1024 * 1024) {
      return `${(value / (1024 * 1024)).toFixed(1)} MB`;
    }

    if (value >= 1024) {
      return `${(value / 1024).toFixed(1)} KB`;
    }

    return `${value} B`;
  }

  private formatPrice(): string {
    const plan = this.plan();
    const amount = plan?.price_monthly_amount ?? 0;
    const currency = plan?.currency ?? 'USD';

    if (amount === 0) {
      return '$0';
    }

    return new Intl.NumberFormat('en-US', {
      style: 'currency',
      currency,
      maximumFractionDigits: 0,
    }).format(amount / 100);
  }
}
