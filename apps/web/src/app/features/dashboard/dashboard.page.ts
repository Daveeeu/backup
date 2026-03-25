import { Component, computed, signal } from '@angular/core';
import { runtimeConfig } from '../../core/config/runtime-config';

type TenantSummary = {
  id: string;
  name: string;
  plan: string;
  protectedAssets: number;
  nextBackup: string;
  restoreRto: string;
  region: string;
};

type SurfaceMetric = {
  label: string;
  value: string;
  detail: string;
  tone: 'primary' | 'success' | 'warning';
};

type WorkflowCard = {
  title: string;
  summary: string;
  status: string;
};

@Component({
  selector: 'app-dashboard-page',
  standalone: true,
  templateUrl: './dashboard.page.html',
  styleUrl: './dashboard.page.scss',
})
export class DashboardPageComponent {
  protected readonly config = runtimeConfig;
  protected readonly apiHealthUrl = `${runtimeConfig.apiBaseUrl}/health`;

  protected readonly tenants: TenantSummary[] = [
    {
      id: 'northstar',
      name: 'Northstar Labs',
      plan: 'Scale',
      protectedAssets: 28,
      nextBackup: 'Today, 23:30 UTC',
      restoreRto: '< 15 min',
      region: 'eu-central-1',
    },
    {
      id: 'atlas',
      name: 'Atlas Freight',
      plan: 'Growth',
      protectedAssets: 12,
      nextBackup: 'Today, 22:45 UTC',
      restoreRto: '< 30 min',
      region: 'eu-west-1',
    },
    {
      id: 'pixel',
      name: 'Pixel Forge',
      plan: 'Enterprise',
      protectedAssets: 41,
      nextBackup: 'Tomorrow, 00:10 UTC',
      restoreRto: '< 10 min',
      region: 'us-east-1',
    },
  ];

  protected readonly selectedTenantId = signal(this.tenants[0].id);

  protected readonly activeTenant = computed(
    () =>
      this.tenants.find((tenant) => tenant.id === this.selectedTenantId()) ??
      this.tenants[0],
  );

  protected readonly metrics = computed<SurfaceMetric[]>(() => {
    const tenant = this.activeTenant();

    return [
      {
        label: 'Protected assets',
        value: tenant.protectedAssets.toString(),
        detail: `${tenant.plan} plan scope`,
        tone: 'primary',
      },
      {
        label: 'Restore target',
        value: tenant.restoreRto,
        detail: 'Current operational objective',
        tone: 'success',
      },
      {
        label: 'Next scheduled run',
        value: tenant.nextBackup,
        detail: `Region ${tenant.region}`,
        tone: 'warning',
      },
    ];
  });

  protected readonly workflows: WorkflowCard[] = [
    {
      title: 'Database backup orchestration',
      summary: 'Queue-backed execution with tenant-aware storage paths and auditable job states.',
      status: 'Foundation ready',
    },
    {
      title: 'Restore approval gates',
      summary: 'Human-reviewed restores, scoped targets, and rollback-safe workflow checkpoints.',
      status: 'UI shell ready',
    },
    {
      title: 'Outbound agent sessions',
      summary: 'No inbound ports on managed servers. Agents dial out to the control plane.',
      status: 'Protocol placeholder',
    },
  ];

  protected readonly guardrails = [
    'Tenant-scoped storage conventions',
    'Redis-backed job orchestration',
    'S3 / MinIO compatible artifact flow',
    'Responsive operator console shell',
  ];

  protected readonly activity = [
    'Queued full PostgreSQL backup for Northstar Labs',
    'Validated MinIO bucket and retention namespace',
    'Agent heartbeat placeholder received from staging fleet',
  ];

  protected selectTenant(tenantId: string): void {
    this.selectedTenantId.set(tenantId);
  }
}
