import { TestBed } from '@angular/core/testing';
import { DashboardPageComponent } from './dashboard.page';
import { provideRouter } from '@angular/router';
import { provideHttpClient } from '@angular/common/http';
import { signal } from '@angular/core';
import { WorkspaceSubscriptionSummaryService } from '../../../core/subscription/workspace-subscription-summary.service';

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
            limitState: signal(summarySignal().limit_state).asReadonly(),
            managedStorage: signal(summarySignal().managed_storage).asReadonly(),
            usage: signal(summarySignal().usage).asReadonly(),
            refresh: async () => summarySignal(),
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
