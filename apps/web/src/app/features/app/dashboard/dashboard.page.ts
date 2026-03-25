import { Component, computed, inject } from '@angular/core';
import { runtimeConfig } from '../../../core/config/runtime-config';
import { AuthSessionService } from '../../../core/auth/auth-session.service';
import { UiPanelComponent } from '../../../shared/ui/panel/ui-panel.component';

type DashboardMetric = {
  label: string;
  value: string;
  detail: string;
  tone: 'default' | 'success' | 'warning';
};

@Component({
  selector: 'app-dashboard-page',
  standalone: true,
  imports: [UiPanelComponent],
  templateUrl: './dashboard.page.html',
  styleUrl: './dashboard.page.scss',
})
export class DashboardPageComponent {
  private readonly auth = inject(AuthSessionService);

  protected readonly user = this.auth.user;
  protected readonly currentWorkspace = this.auth.currentWorkspace;
  protected readonly runtimeConfig = runtimeConfig;
  protected readonly metrics = computed<DashboardMetric[]>(() => [
    {
      label: 'Recovery objective',
      value: '< 15 min',
      detail: 'Target restore time for critical PostgreSQL workloads',
      tone: 'success',
    },
    {
      label: 'Agent connectivity',
      value: 'Outbound-only',
      detail: 'No public inbound ports required on managed servers',
      tone: 'default',
    },
    {
      label: 'Storage posture',
      value: 'S3 compatible',
      detail: 'Primary artifact pipeline ready for MinIO and cloud buckets',
      tone: 'warning',
    },
  ]);
  protected readonly priorities = [
    'Connect the first Linux or Docker agent to the relay channel.',
    'Define workspace-specific backup schedules and retention classes.',
    'Add operator invitations and tighten role-based access before production rollout.',
  ];
  protected readonly platformSignals = [
    'Sanctum bearer auth and workspace switching are ready.',
    'Toast notifications and guarded routes are active in the console.',
    'The app shell is prepared for backup jobs, audit trails, and agent views.',
  ];
}
