import { Component, OnInit, computed, inject } from '@angular/core';
import { RouterLink } from '@angular/router';
import { AuthSessionService } from '../../../core/auth/auth-session.service';
import { runtimeConfig } from '../../../core/config/runtime-config';
import { getApiErrorMessage } from '../../../core/http/api-error.utils';
import { NotificationService } from '../../../core/notifications/notification.service';
import {
  StorageMode,
  StorageModeAvailabilityItem,
  WorkspaceUsageMetric,
} from '../../../core/resources/workspace-resources.models';
import { WorkspaceStorageModeService } from '../../../core/storage/workspace-storage-mode.service';
import { WorkspaceSubscriptionSummaryService } from '../../../core/subscription/workspace-subscription-summary.service';
import { AdminPageHeaderComponent } from '../../../shared/admin-ui/page-header/admin-page-header.component';
import { AdminStatCardComponent } from '../../../shared/admin-ui/stat-card/admin-stat-card.component';
import { UiButtonComponent } from '../../../shared/ui/button/ui-button.component';
import { UiPanelComponent } from '../../../shared/ui/panel/ui-panel.component';
import { UiSkeletonComponent } from '../../../shared/ui/skeleton/ui-skeleton.component';
import { UiStatusBadgeComponent } from '../../../shared/ui/status-badge/ui-status-badge.component';

type UsageCard = WorkspaceUsageMetric & {
  detail: string;
  state: 'healthy' | 'warning' | 'danger';
};

type OnboardingCheck = {
  label: string;
  detail: string;
  ready: boolean;
};

type ManagedStorageInfoCard = {
  label: string;
  value: string;
  detail: string;
};

type ManagedStorageWarningState = {
  tone: 'warning' | 'danger';
  title: string;
  detail: string;
};

@Component({
  selector: 'app-dashboard-page',
  standalone: true,
  imports: [
    RouterLink,
    AdminPageHeaderComponent,
    AdminStatCardComponent,
    UiButtonComponent,
    UiPanelComponent,
    UiSkeletonComponent,
    UiStatusBadgeComponent,
  ],
  templateUrl: './dashboard.page.html',
  styleUrl: './dashboard.page.scss',
})
export class DashboardPageComponent implements OnInit {
  private readonly auth = inject(AuthSessionService);
  private readonly notifications = inject(NotificationService);
  private readonly subscriptionSummary = inject(WorkspaceSubscriptionSummaryService);
  private readonly workspaceStorageModes = inject(WorkspaceStorageModeService);

  protected readonly user = this.auth.user;
  protected readonly currentWorkspace = this.auth.currentWorkspace;
  protected readonly runtimeConfig = runtimeConfig;
  protected readonly summary = this.subscriptionSummary.summary;
  protected readonly loading = this.subscriptionSummary.loading;
  protected readonly summaryError = this.subscriptionSummary.error;
  protected readonly plan = this.subscriptionSummary.plan;
  protected readonly subscription = this.subscriptionSummary.subscription;
  protected readonly limitState = this.subscriptionSummary.limitState;
  protected readonly managedStorage = this.subscriptionSummary.managedStorage;
  protected readonly storageModeAvailability = this.workspaceStorageModes.availability;
  protected readonly storageModeOnboarding = this.workspaceStorageModes.onboarding;
  protected readonly storageModeLoading = this.workspaceStorageModes.loading;
  protected readonly storageModeSaving = this.workspaceStorageModes.saving;
  protected readonly storageModeError = this.workspaceStorageModes.error;
  protected readonly customerManagedOption = this.workspaceStorageModes.customerManaged;
  protected readonly platformManagedOption = this.workspaceStorageModes.platformManaged;
  protected readonly defaultStorageMode = this.workspaceStorageModes.defaultStorageMode;
  protected readonly planPriceLabel = computed(() => this.formatPrice());
  protected readonly hasTrackedSubscription = computed(() => {
    const subscription = this.subscription();

    return Boolean(
      subscription?.current_period_start ||
      subscription?.current_period_end ||
      subscription?.trial_ends_at,
    );
  });
  protected readonly subscriptionStatusLabel = computed(
    () =>
      this.subscription()?.status_label ??
      this.formatLabel(this.subscription()?.status ?? 'active'),
  );
  protected readonly managedStorageUsageLabel = computed(() => {
    const managed = this.managedStorage();

    if (!managed?.quota_bytes) {
      return 'Managed storage is not allocated on this workspace.';
    }

    const reservedBytes = managed.reserved_bytes ?? 0;
    const committed = `${this.formatBytes(managed.usage_bytes)} / ${this.formatBytes(managed.quota_bytes)}`;

    if (reservedBytes <= 0) {
      return committed;
    }

    return `${committed} · ${this.formatBytes(reservedBytes)} reserved`;
  });
  protected readonly managedStorageWarning = computed<ManagedStorageWarningState | null>(() => {
    const managed = this.managedStorage();

    if (!managed?.available) {
      return null;
    }

    if (managed.ready && (managed.remaining_bytes ?? 1) <= 0) {
      return {
        tone: 'danger',
        title: 'Platform-managed quota is exhausted',
        detail:
          'New platform-managed backup jobs stay blocked until reserved or committed capacity is reclaimed.',
      };
    }

    if (
      managed.ready &&
      ((managed.reserved_bytes ?? 0) > 0 || (managed.usage_percentage ?? 0) >= 80)
    ) {
      return {
        tone: 'warning',
        title: 'Platform-managed capacity is getting tight',
        detail:
          (managed.reserved_bytes ?? 0) > 0
            ? `${this.formatBytes(managed.reserved_bytes ?? 0)} is already reserved for queued or running backup jobs.`
            : 'The next platform-managed backup may be rejected if it exceeds the remaining quota.',
      };
    }

    return null;
  });
  protected readonly managedStorageLifecycleWarning = computed<ManagedStorageWarningState | null>(
    () => {
      const managed = this.managedStorage();

      if (managed?.degradation?.active) {
        return {
          tone: managed.degradation.reason === 'subscription_past_due' ? 'danger' : 'warning',
          title: `${managed.subscription_status_label ?? 'Subscription'} blocks new managed backups`,
          detail:
            managed.degradation.summary ??
            'Existing platform-managed artifacts remain visible, but new managed backup jobs stay blocked until the subscription becomes write-eligible again.',
        };
      }

      if (!this.hasTrackedSubscription()) {
        return {
          tone: 'warning',
          title: 'No commercial subscription lifecycle is tracked yet',
          detail:
            'This workspace currently relies on seeded plan defaults. Keep the storage mode explicit and use customer-managed storage until a qualifying subscription state is attached.',
        };
      }

      return null;
    },
  );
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
          (this.customerManagedOption()?.ready ?? false) ||
          (this.platformManagedOption()?.ready ?? false),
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
  protected readonly platformSetupChecks = computed<OnboardingCheck[]>(() => {
    const onboarding = this.storageModeOnboarding();
    const platform = this.platformManagedOption();

    return [
      {
        label: 'Subscription feature',
        detail: 'The active workspace plan must expose platform-managed storage.',
        ready: onboarding?.feature_enabled ?? false,
      },
      {
        label: 'Legal package',
        detail: 'Every current managed storage document version must be accepted first.',
        ready: onboarding?.legal_accepted ?? false,
      },
      {
        label: 'Quota and retention',
        detail: 'Workspace quota and retention ceilings stay visible before the mode is selected.',
        ready: (platform?.quota_bytes ?? 0) > 0 && (onboarding?.retention_limit_days ?? 0) > 0,
      },
      {
        label: 'Destination provisioned',
        detail:
          'A platform-managed storage target is provisioned for policy selection after consent.',
        ready: onboarding?.target !== null,
      },
    ];
  });
  protected readonly platformSetupReadyCount = computed(
    () => this.platformSetupChecks().filter((item) => item.ready).length,
  );
  protected readonly managedStorageInfoCards = computed<ManagedStorageInfoCard[]>(() => {
    const onboarding = this.storageModeOnboarding();
    const platform = this.platformManagedOption();
    const retentionDays =
      onboarding?.retention_limit_days ?? this.managedStorage()?.retention_limit_days;

    return [
      {
        label: 'Platform tier',
        value: onboarding?.storage_notice.title ?? 'Platform-managed object storage',
        detail:
          onboarding?.storage_notice.summary ??
          'Artifacts are stored on platform infrastructure instead of a workspace-owned bucket.',
      },
      {
        label: 'Quota',
        value:
          platform?.quota_bytes !== null && platform?.quota_bytes !== undefined
            ? `${this.formatBytes(platform.quota_bytes)} allocated`
            : 'Plan gated',
        detail:
          platform?.quota_bytes !== null && platform?.quota_bytes !== undefined
            ? `${this.formatBytes(platform.usage_bytes ?? 0)} committed${
                (platform.reserved_bytes ?? 0) > 0
                  ? `, ${this.formatBytes(platform.reserved_bytes ?? 0)} reserved for queued jobs.`
                  : ' across platform-managed artifacts.'
              }`
            : 'Managed quota appears only on workspaces whose plan enables the feature.',
      },
      {
        label: 'Retention',
        value: retentionDays ? `${retentionDays} day cap` : 'Policy-bound',
        detail:
          retentionDays !== null && retentionDays !== undefined
            ? `Policies targeting platform-managed storage cannot exceed ${retentionDays} retention days on this plan.`
            : 'Retention stays capped by the active workspace plan.',
      },
      {
        label: 'Deletion',
        value: onboarding?.deletion_notice.title ?? 'Retention-based purge',
        detail:
          onboarding?.deletion_notice.summary ??
          'Expired artifacts are scheduled for purge and quota is reclaimed after deletion completes.',
      },
    ];
  });

  async ngOnInit(): Promise<void> {
    await Promise.all([this.reloadSummary(), this.workspaceStorageModes.refresh()]);
  }

  protected async reloadSummary(): Promise<void> {
    await this.subscriptionSummary.refresh();
  }

  protected async reloadStorageModes(): Promise<void> {
    await this.workspaceStorageModes.refresh();
  }

  protected async setDefaultStorageMode(storageMode: StorageMode): Promise<void> {
    if (this.defaultStorageMode() === storageMode) {
      return;
    }

    try {
      await this.workspaceStorageModes.setDefaultStorageMode(storageMode);
      await this.subscriptionSummary.refresh();
      this.notifications.success(
        'Default storage mode updated',
        storageMode === 'platform_managed'
          ? 'New policies will default to platform-managed storage where the workspace is fully entitled.'
          : 'New policies will default to customer-managed storage until operators choose otherwise.',
      );
    } catch (error) {
      this.notifications.danger(
        'Storage mode update failed',
        getApiErrorMessage(error, 'The workspace default storage mode could not be updated.'),
      );
    }
  }

  protected usageValue(metric: UsageCard): string {
    return metric.limit === null ? `${metric.current}` : `${metric.current} / ${metric.limit}`;
  }

  protected storageModeStateLabel(option: StorageModeAvailabilityItem | null): string {
    if (!option) {
      return 'Unavailable';
    }

    if (option.mode === 'customer_managed') {
      return option.ready ? 'Ready' : 'Setup needed';
    }

    if (option.ready) {
      return 'Ready';
    }

    if (option.available) {
      return option.requires_legal_acceptance ? 'Consent required' : 'Config issue';
    }

    return 'Plan locked';
  }

  protected platformModeActionLabel(): string {
    const option = this.platformManagedOption();
    const onboarding = this.storageModeOnboarding();

    if (this.defaultStorageMode() === 'platform_managed') {
      return 'Current default';
    }

    if (option?.eligible) {
      return 'Set as default';
    }

    if (onboarding?.feature_enabled && !onboarding.legal_accepted) {
      return 'Review legal package';
    }

    return 'Plan required';
  }

  protected isModeDefault(storageMode: StorageMode): boolean {
    return this.defaultStorageMode() === storageMode;
  }

  protected platformModeDisabled(): boolean {
    return !this.platformManagedOption()?.eligible || this.isModeDefault('platform_managed');
  }

  protected customerModeDisabled(): boolean {
    return this.isModeDefault('customer_managed') || this.storageModeSaving();
  }

  protected platformModeSummary(): string {
    const onboarding = this.storageModeOnboarding();
    const option = this.platformManagedOption();

    if (!option?.available) {
      return 'Platform-managed storage stays locked behind a qualifying workspace plan.';
    }

    if (!onboarding?.configured) {
      return 'This environment does not currently expose the platform-managed object storage runtime.';
    }

    if (!onboarding.legal_accepted) {
      return 'The plan is entitled, but every current managed storage document still needs explicit workspace acceptance.';
    }

    return 'Backups stored here land on platform infrastructure with quota and retention enforcement.';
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

  private formatLabel(value: string): string {
    return value.replaceAll('_', ' ');
  }
}
