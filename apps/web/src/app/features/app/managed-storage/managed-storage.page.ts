import { Component, OnInit, computed, inject } from '@angular/core';
import { RouterLink } from '@angular/router';
import { AuthSessionService } from '../../../core/auth/auth-session.service';
import { getApiErrorMessage } from '../../../core/http/api-error.utils';
import { NotificationService } from '../../../core/notifications/notification.service';
import { StorageMode } from '../../../core/resources/workspace-resources.models';
import { WorkspaceStorageModeService } from '../../../core/storage/workspace-storage-mode.service';
import { WorkspaceSubscriptionSummaryService } from '../../../core/subscription/workspace-subscription-summary.service';
import { UiButtonComponent } from '../../../shared/ui/button/ui-button.component';
import { UiPanelComponent } from '../../../shared/ui/panel/ui-panel.component';
import { UiSkeletonComponent } from '../../../shared/ui/skeleton/ui-skeleton.component';
import { UiStatusBadgeComponent } from '../../../shared/ui/status-badge/ui-status-badge.component';

type BadgeTone = 'neutral' | 'accent' | 'success' | 'warning' | 'danger';

type PlanMarketingCard = {
  code: string;
  name: string;
  priceLabel: string;
  summary: string;
  managedStorage: string;
  quota: string;
  retention: string;
  support: string;
  cta: string;
};

type AccessState = {
  tone: BadgeTone;
  badge: string;
  title: string;
  detail: string;
  ctaLabel: string;
  ctaRoute: string;
};

type HighlightCard = {
  label: string;
  value: string;
  detail: string;
  tone: BadgeTone;
  progress: number | null;
};

type LifecycleCard = {
  label: string;
  value: string;
  detail: string;
};

const MANAGED_STORAGE_PLAN_GUIDE: PlanMarketingCard[] = [
  {
    code: 'free',
    name: 'Free',
    priceLabel: '$0',
    summary: 'Starter plan for teams that keep artifacts in customer-managed buckets.',
    managedStorage: 'Not included',
    quota: '0 GB',
    retention: 'Up to 7 days',
    support: 'Standard async support placeholder',
    cta: 'Customer-managed only',
  },
  {
    code: 'pro',
    name: 'Pro',
    priceLabel: '$99',
    summary: 'Managed storage, higher backup scale and a longer retention envelope.',
    managedStorage: 'Included',
    quota: '250 GB',
    retention: 'Up to 30 days',
    support: 'Priority support placeholder disabled',
    cta: 'Managed storage eligible',
  },
  {
    code: 'business',
    name: 'Business',
    priceLabel: '$299',
    summary: 'Larger managed storage capacity and plan shape ready for premium service tiers.',
    managedStorage: 'Included',
    quota: '2 TB',
    retention: 'Up to 365 days',
    support: 'Priority support placeholder enabled',
    cta: 'High-capacity managed storage',
  },
];

@Component({
  selector: 'app-managed-storage-page',
  standalone: true,
  imports: [
    RouterLink,
    UiButtonComponent,
    UiPanelComponent,
    UiSkeletonComponent,
    UiStatusBadgeComponent,
  ],
  templateUrl: './managed-storage.page.html',
  styleUrl: './managed-storage.page.scss',
})
export class ManagedStoragePageComponent implements OnInit {
  private readonly auth = inject(AuthSessionService);
  private readonly notifications = inject(NotificationService);
  private readonly subscriptionSummary = inject(WorkspaceSubscriptionSummaryService);
  private readonly storageModes = inject(WorkspaceStorageModeService);

  protected readonly currentWorkspace = this.auth.currentWorkspace;
  protected readonly loading = computed(
    () => this.subscriptionSummary.loading() || this.storageModes.loading(),
  );
  protected readonly pageError = computed(
    () => this.subscriptionSummary.error() ?? this.storageModes.error(),
  );
  protected readonly summary = this.subscriptionSummary.summary;
  protected readonly plan = this.subscriptionSummary.plan;
  protected readonly subscription = this.subscriptionSummary.subscription;
  protected readonly managedStorage = this.subscriptionSummary.managedStorage;
  protected readonly onboarding = this.storageModes.onboarding;
  protected readonly platformManagedOption = this.storageModes.platformManaged;
  protected readonly defaultStorageMode = this.storageModes.defaultStorageMode;
  protected readonly modeSaving = this.storageModes.saving;
  protected readonly planCards = computed(() =>
    MANAGED_STORAGE_PLAN_GUIDE.map((card) => ({
      ...card,
      isCurrent: this.plan()?.code === card.code,
    })),
  );
  protected readonly hasTrackedSubscription = computed(() => {
    const subscription = this.subscription();

    return Boolean(
      subscription?.current_period_start ||
      subscription?.current_period_end ||
      subscription?.trial_ends_at,
    );
  });
  protected readonly accessState = computed<AccessState>(() => {
    const managed = this.managedStorage();

    if (!managed) {
      return {
        tone: 'warning',
        badge: 'Unavailable',
        title: 'Platform-managed storage state is not available yet.',
        detail:
          'Refresh the workspace summary to load plan entitlements, consent status and quota posture.',
        ctaLabel: 'Retry loading',
        ctaRoute: '/app/managed-storage',
      };
    }

    if (managed.ready) {
      return {
        tone: 'success',
        badge: 'Ready',
        title: 'Platform-managed storage can be activated for new backup policies.',
        detail:
          'The workspace plan, legal package, quota visibility and platform-managed destination are aligned for a controlled rollout.',
        ctaLabel: 'Review legal record',
        ctaRoute: '/app/compliance',
      };
    }

    if (managed.degradation?.active) {
      return {
        tone: managed.degradation.reason === 'subscription_past_due' ? 'danger' : 'warning',
        badge: 'Restricted',
        title: `${managed.subscription_status_label ?? 'Subscription'} blocks new managed backups.`,
        detail:
          managed.degradation.summary ??
          'Existing platform-managed artifacts stay visible for retention, purge and restore workflows, but new platform-managed backups stay blocked until the subscription becomes active again.',
        ctaLabel: 'Open compliance history',
        ctaRoute: '/app/compliance',
      };
    }

    if (!managed.plan_feature_enabled) {
      return {
        tone: 'warning',
        badge: 'Plan gated',
        title: 'This workspace plan does not include platform-managed storage.',
        detail:
          'Customer-managed storage still works, but platform-managed backups only unlock on eligible plans such as Pro or Business.',
        ctaLabel: 'Compare plan capabilities',
        ctaRoute: '/app/managed-storage',
      };
    }

    if (!managed.configured) {
      return {
        tone: 'warning',
        badge: 'Environment issue',
        title: 'The platform-managed storage runtime is not configured in this environment.',
        detail:
          'The legal flow can still be reviewed, but the platform-managed destination cannot be enabled until the runtime credentials and bucket are configured.',
        ctaLabel: 'Review legal package',
        ctaRoute: '/app/compliance',
      };
    }

    if (managed.requires_terms_acceptance) {
      return {
        tone: 'accent',
        badge: 'Consent required',
        title: 'Legal acceptance is the remaining step before activation.',
        detail:
          'An operator must review and confirm each current platform-managed storage document version before any new policy can default to platform-managed storage.',
        ctaLabel: 'Review legal package',
        ctaRoute: '/app/compliance',
      };
    }

    return {
      tone: 'neutral',
      badge: 'Pending',
      title: 'Platform-managed storage is still preparing workspace state.',
      detail:
        'The workspace already has an entitled plan, but one or more setup prerequisites still need attention before activation.',
      ctaLabel: 'Review legal package',
      ctaRoute: '/app/compliance',
    };
  });
  protected readonly usageHighlights = computed<HighlightCard[]>(() => {
    const managed = this.managedStorage();
    const legal = managed?.legal;

    return [
      {
        label: 'Managed quota',
        value:
          managed?.quota_bytes != null && managed.quota_bytes > 0
            ? this.formatBytes(managed.quota_bytes)
            : 'Plan gated',
        detail:
          managed?.quota_bytes != null && managed.quota_bytes > 0
            ? 'Total platform-managed capacity attached to this workspace.'
            : 'No platform-managed storage allocation exists on the current plan.',
        tone: managed?.quota_bytes ? 'accent' : 'neutral',
        progress: managed?.usage_percentage ?? null,
      },
      {
        label: 'Committed usage',
        value: this.formatBytes(managed?.usage_bytes ?? 0),
        detail:
          (managed?.reserved_bytes ?? 0) > 0
            ? `${this.formatBytes(managed?.reserved_bytes ?? 0)} is currently reserved by queued jobs.`
            : 'Already uploaded managed artifacts count toward this number.',
        tone:
          (managed?.usage_percentage ?? 0) >= 95
            ? 'danger'
            : (managed?.usage_percentage ?? 0) >= 80
              ? 'warning'
              : 'success',
        progress: managed?.usage_percentage ?? null,
      },
      {
        label: 'Remaining headroom',
        value:
          managed?.remaining_bytes != null
            ? this.formatBytes(managed.remaining_bytes)
            : 'Not allocated',
        detail:
          managed?.remaining_bytes != null
            ? 'Available capacity before a new managed backup gets rejected by quota enforcement.'
            : 'Remaining headroom appears only when a plan allocates managed storage.',
        tone:
          managed?.remaining_bytes === 0
            ? 'danger'
            : (managed?.remaining_bytes ?? 0) > 0
              ? 'success'
              : 'neutral',
        progress:
          managed?.quota_bytes && managed.remaining_bytes != null
            ? Math.max(100 - (managed.usage_percentage ?? 0), 0)
            : null,
      },
      {
        label: 'Retention cap',
        value:
          managed?.retention_limit_days != null
            ? `${managed.retention_limit_days} days`
            : 'Policy bound',
        detail:
          managed?.retention_limit_days != null
            ? 'Policies targeting platform-managed storage cannot exceed this retention window.'
            : 'Retention ceilings are inherited from the active workspace plan.',
        tone: 'accent',
        progress: null,
      },
      {
        label: 'Legal package',
        value: `${legal?.accepted_document_count ?? 0}/${legal?.required_document_count ?? 0}`,
        detail: legal?.all_required_accepted
          ? 'Every current required document version is accepted for this workspace.'
          : 'The workspace still needs explicit acceptance before platform-managed storage can be activated.',
        tone: legal?.all_required_accepted ? 'success' : 'warning',
        progress: legal?.required_document_count
          ? Math.round((legal.accepted_document_count / legal.required_document_count) * 100)
          : null,
      },
    ];
  });
  protected readonly lifecycleCards = computed<LifecycleCard[]>(() => {
    const onboarding = this.onboarding();
    const managed = this.managedStorage();

    return [
      {
        label: 'Storage location',
        value: onboarding?.storage_notice.title ?? 'Platform-managed infrastructure',
        detail:
          onboarding?.storage_notice.summary ??
          'Artifacts are stored on platform infrastructure instead of a customer-owned bucket.',
      },
      {
        label: 'Deletion policy',
        value: onboarding?.deletion_notice.title ?? 'Retention-based purge',
        detail:
          onboarding?.deletion_notice.summary ??
          'Expired artifacts are scheduled for purge and quota is reclaimed after deletion completes.',
      },
      {
        label: 'Workspace setting',
        value: this.defaultStorageMode().replaceAll('_', ' '),
        detail:
          this.defaultStorageMode() === 'platform_managed'
            ? 'New backup policies default to the platform-managed destination while the workspace stays fully entitled.'
            : 'New backup policies still default to customer-managed storage unless an operator switches them.',
      },
      {
        label: 'Subscription state',
        value:
          this.subscription()?.status_label ??
          (this.subscription()?.status ?? 'active').replaceAll('_', ' '),
        detail:
          (managed?.subscription_allows_writes ?? true)
            ? 'The current subscription state allows new platform-managed backups.'
            : 'Existing artifacts remain visible, but new platform-managed backups stay blocked until the subscription returns to an active write-eligible state.',
      },
    ];
  });
  protected readonly entitlementBullets = computed(() => {
    const onboarding = this.onboarding();
    const managed = this.managedStorage();

    return [
      {
        label: 'Feature flag',
        detail:
          onboarding?.plan_feature_enabled || managed?.plan_feature_enabled
            ? 'This workspace plan includes platform-managed storage.'
            : 'The current plan does not expose platform-managed storage yet.',
      },
      {
        label: 'Legal acceptance',
        detail: onboarding?.legal_accepted
          ? 'All required legal documents are accepted on the current published versions.'
          : 'Platform-managed storage remains gated until the workspace confirms each required document.',
      },
      {
        label: 'Quota visibility',
        detail:
          managed?.quota_bytes != null
            ? `${this.formatBytes(managed.quota_bytes)} total quota with ${this.formatBytes(
                managed.remaining_bytes ?? 0,
              )} currently free.`
            : 'No managed storage quota is attached to this workspace yet.',
      },
      {
        label: 'Retention boundary',
        detail:
          managed?.retention_limit_days != null
            ? `Retention stays capped at ${managed.retention_limit_days} days for platform-managed artifacts on this plan.`
            : 'Retention remains governed by workspace plan limits.',
      },
    ];
  });

  async ngOnInit(): Promise<void> {
    await Promise.all([this.subscriptionSummary.refresh(), this.storageModes.refresh()]);
  }

  protected async reload(): Promise<void> {
    await Promise.all([this.subscriptionSummary.refresh(), this.storageModes.refresh()]);
  }

  protected async setDefaultStorageMode(mode: StorageMode): Promise<void> {
    if (this.defaultStorageMode() === mode) {
      return;
    }

    try {
      await this.storageModes.setDefaultStorageMode(mode);
      await this.subscriptionSummary.refresh();
      this.notifications.success(
        'Default storage mode updated',
        mode === 'platform_managed'
          ? 'New backup policies now default to platform-managed storage where the workspace stays eligible.'
          : 'New backup policies now default back to customer-managed storage.',
      );
    } catch (error) {
      this.notifications.danger(
        'Storage mode update failed',
        getApiErrorMessage(error, 'The default storage mode could not be updated right now.'),
      );
    }
  }

  protected comparisonTone(code: string): BadgeTone {
    if (this.plan()?.code === code) {
      return 'accent';
    }

    return code === 'free' ? 'neutral' : 'success';
  }

  protected canSetPlatformManagedDefault(): boolean {
    return Boolean(this.platformManagedOption()?.eligible) && !this.modeSaving();
  }

  protected canSetCustomerManagedDefault(): boolean {
    return this.defaultStorageMode() !== 'customer_managed' && !this.modeSaving();
  }

  protected formatDate(value: string | null | undefined): string {
    if (!value) {
      return 'Not recorded';
    }

    return new Intl.DateTimeFormat('en-US', {
      dateStyle: 'medium',
      timeStyle: 'short',
    }).format(new Date(value));
  }

  protected formatBytes(value: number): string {
    if (!Number.isFinite(value) || value <= 0) {
      return '0 B';
    }

    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    let size = value;
    let unitIndex = 0;

    while (size >= 1024 && unitIndex < units.length - 1) {
      size /= 1024;
      unitIndex += 1;
    }

    return `${size.toFixed(size >= 10 || unitIndex === 0 ? 0 : 1)} ${units[unitIndex]}`;
  }
}
