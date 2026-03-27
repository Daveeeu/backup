import { TestBed } from '@angular/core/testing';
import { DashboardPageComponent } from './dashboard.page';
import { provideRouter } from '@angular/router';
import { provideHttpClient } from '@angular/common/http';
import { signal } from '@angular/core';
import { WorkspaceSubscriptionSummaryService } from '../../../core/subscription/workspace-subscription-summary.service';
import { WorkspaceStorageModeService } from '../../../core/storage/workspace-storage-mode.service';

describe('DashboardPageComponent', () => {
  beforeEach(async () => {
    const summarySignal = signal({
      workspace_id: 1,
      plan: {
        code: 'free',
        name: 'Free',
        description: 'Starter workspace plan',
        currency: 'USD',
        price_monthly_amount: 0,
        is_free: true,
        features: {
          managed_storage_enabled: false,
        },
        limits: {},
      },
      subscription: {
        status: 'active',
        status_label: 'Active',
        managed_storage_write_access: true,
        current_period_start: null,
        current_period_end: null,
        trial_ends_at: null,
      },
      usage: [
        {
          key: 'agents',
          label: 'Agents',
          description: 'Connected agents',
          unit: 'count' as const,
          current: 1,
          limit: 2,
          remaining: 1,
          reached: false,
          utilization_percentage: 50,
        },
      ],
      limit_state: {
        has_reached_limit: false,
        reached_metrics: [],
      },
      enabled_features: [],
      managed_storage: {
        plan_feature_enabled: false,
        subscription_status: 'active',
        subscription_status_label: 'Active',
        subscription_allows_writes: true,
        available: false,
        configured: true,
        ready: false,
        quota_gb: 0,
        quota_bytes: 0,
        usage_bytes: 0,
        remaining_bytes: 0,
        usage_percentage: 0,
        retention_limit_days: 7,
        requires_terms_acceptance: false,
        degradation: {
          active: false,
          mode: 'none',
          reason: null,
          allows_existing_artifacts: false,
          allows_new_backups: true,
          status_label: 'Active',
          summary: null,
        },
        legal: {
          feature_key: 'managed_storage_enabled',
          all_required_accepted: false,
          required_document_count: 3,
          accepted_document_count: 0,
          accepted_document_codes: [],
          missing_document_codes: [
            'managed_storage_terms',
            'data_processing_notice',
            'retention_and_deletion_notice',
          ],
          documents: [],
          last_accepted_at: null,
        },
        terms: {
          version: '2026-03-managed-storage-v1',
          title: 'Platform-managed storage terms',
          document_uri: null,
          accepted: false,
          accepted_version: null,
          accepted_at: null,
          accepted_by: null,
        },
        target: null,
      },
      upgrade: {
        billing_enabled: false,
        title: 'Upgrade placeholder',
        description: 'Billing disabled',
        cta_label: 'Upgrade coming soon',
      },
    });
    const availabilitySignal = signal({
      default_storage_mode: 'customer_managed' as const,
      modes: {
        customer_managed: {
          mode: 'customer_managed' as const,
          label: 'Customer-managed storage',
          description: 'Workspace-owned storage',
          available: true,
          eligible: true,
          ready: false,
          blocked_reason: 'missing_customer_storage_target',
          target_count: 0,
          default_target_id: null,
        },
        platform_managed: {
          mode: 'platform_managed' as const,
          label: 'Platform-managed storage',
          description: 'Platform storage',
          available: false,
          eligible: false,
          ready: false,
          blocked_reason: 'feature_unavailable',
          target_count: 0,
          default_target_id: null,
          quota_bytes: 0,
          usage_bytes: 0,
          remaining_bytes: 0,
          retention_limit_days: 7,
        },
      },
    });
    const onboardingSignal = signal({
      default_storage_mode: 'customer_managed' as const,
      feature_enabled: false,
      plan_feature_enabled: false,
      available: false,
      configured: true,
      subscription_status: 'active',
      subscription_status_label: 'Active',
      subscription_allows_writes: true,
      legal_accepted: false,
      ready: false,
      quota_gb: 0,
      quota_bytes: 0,
      usage_bytes: 0,
      remaining_bytes: 0,
      usage_percentage: 0,
      retention_limit_days: 7,
      requires_terms_acceptance: false,
      blocked_reason: 'feature_unavailable',
      degradation: {
        active: false,
        mode: 'none' as const,
        reason: null,
        allows_existing_artifacts: false,
        allows_new_backups: true,
        status_label: 'Active',
        summary: null,
      },
      legal: summarySignal().managed_storage.legal,
      terms: summarySignal().managed_storage.terms,
      target: null,
      storage_notice: {
        title: 'Backups stay on platform infrastructure',
        summary: 'Platform-managed storage keeps backup artifacts on platform infrastructure.',
      },
      deletion_notice: {
        title: 'Retention and deletion stay enforced',
        summary: 'Expired artifacts are purged after retention.',
      },
    });

    await TestBed.configureTestingModule({
      imports: [DashboardPageComponent],
      providers: [
        provideHttpClient(),
        provideRouter([]),
        {
          provide: WorkspaceSubscriptionSummaryService,
          useValue: {
            summary: summarySignal.asReadonly(),
            loading: signal(false).asReadonly(),
            error: signal(null).asReadonly(),
            plan: signal(summarySignal().plan).asReadonly(),
            subscription: signal(summarySignal().subscription).asReadonly(),
            limitState: signal(summarySignal().limit_state).asReadonly(),
            availableFeatures: signal([]).asReadonly(),
            managedStorage: signal(summarySignal().managed_storage).asReadonly(),
            usage: signal(summarySignal().usage).asReadonly(),
            refresh: async () => summarySignal(),
          },
        },
        {
          provide: WorkspaceStorageModeService,
          useValue: {
            loading: signal(false).asReadonly(),
            saving: signal(false).asReadonly(),
            error: signal(null).asReadonly(),
            availability: availabilitySignal.asReadonly(),
            onboarding: onboardingSignal.asReadonly(),
            customerManaged: signal(availabilitySignal().modes.customer_managed).asReadonly(),
            platformManaged: signal(availabilitySignal().modes.platform_managed).asReadonly(),
            defaultStorageMode: signal('customer_managed').asReadonly(),
            refresh: async () => undefined,
            setDefaultStorageMode: async () => undefined,
          },
        },
      ],
    }).compileComponents();
  });

  it('renders the dashboard headline', () => {
    const fixture = TestBed.createComponent(DashboardPageComponent);
    fixture.detectChanges();

    const compiled = fixture.nativeElement as HTMLElement;

    expect(compiled.querySelector('h2')?.textContent).toContain(
      'Subscription-aware backup control plane',
    );
  });
});
