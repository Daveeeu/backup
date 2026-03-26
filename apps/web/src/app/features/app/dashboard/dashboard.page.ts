import { Component, OnInit, computed, inject } from '@angular/core';
import { AuthSessionService } from '../../../core/auth/auth-session.service';
import { runtimeConfig } from '../../../core/config/runtime-config';
import { WorkspaceUsageMetric } from '../../../core/resources/workspace-resources.models';
import { WorkspaceSubscriptionSummaryService } from '../../../core/subscription/workspace-subscription-summary.service';
import { UiButtonComponent } from '../../../shared/ui/button/ui-button.component';
import { UiPanelComponent } from '../../../shared/ui/panel/ui-panel.component';
import { UiSpinnerComponent } from '../../../shared/ui/spinner/ui-spinner.component';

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
  imports: [UiButtonComponent, UiPanelComponent, UiSpinnerComponent],
  templateUrl: './dashboard.page.html',
  styleUrl: './dashboard.page.scss',
})
export class DashboardPageComponent implements OnInit {
  private readonly auth = inject(AuthSessionService);
  private readonly subscriptionSummary = inject(
    WorkspaceSubscriptionSummaryService,
  );

  protected readonly user = this.auth.user;
  protected readonly currentWorkspace = this.auth.currentWorkspace;
  protected readonly runtimeConfig = runtimeConfig;
  protected readonly summary = this.subscriptionSummary.summary;
  protected readonly loading = this.subscriptionSummary.loading;
  protected readonly summaryError = this.subscriptionSummary.error;
  protected readonly plan = this.subscriptionSummary.plan;
  protected readonly limitState = this.subscriptionSummary.limitState;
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
    const metrics = new Map(
      this.subscriptionSummary.usage().map((metric) => [metric.key, metric]),
    );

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
        label: 'Attach user-owned storage',
        detail: 'Artifacts should land directly in S3 or MinIO storage that the customer controls.',
        ready: (metrics.get('storage_targets')?.current ?? 0) > 0,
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
    return metric.limit === null
      ? `${metric.current}`
      : `${metric.current} / ${metric.limit}`;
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
}
