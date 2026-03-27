import { Component, OnInit, computed, inject } from '@angular/core';
import { RouterLink } from '@angular/router';
import { AdminMonitoringService } from '../../../core/admin/admin-monitoring.service';
import {
  ManagedStorageAcceptanceStatus,
  ManagedStorageRetentionState,
  ManagedStorageUsageState,
  ManagedStorageWorkspaceRow,
} from '../../../core/admin/admin-monitoring.models';
import { UiButtonComponent } from '../../../shared/ui/button/ui-button.component';
import { UiPanelComponent } from '../../../shared/ui/panel/ui-panel.component';
import { UiSkeletonComponent } from '../../../shared/ui/skeleton/ui-skeleton.component';
import { UiStatusBadgeComponent } from '../../../shared/ui/status-badge/ui-status-badge.component';

@Component({
  selector: 'app-managed-storage-overview-page',
  standalone: true,
  imports: [
    RouterLink,
    UiButtonComponent,
    UiPanelComponent,
    UiSkeletonComponent,
    UiStatusBadgeComponent,
  ],
  templateUrl: './managed-storage-overview.page.html',
  styleUrl: './managed-storage-overview.page.scss',
})
export class ManagedStorageOverviewPageComponent implements OnInit {
  private readonly monitoring = inject(AdminMonitoringService);

  protected readonly filters = this.monitoring.filters;
  protected readonly overview = this.monitoring.overview;
  protected readonly loading = this.monitoring.overviewLoading;
  protected readonly error = this.monitoring.overviewError;
  protected readonly usageLeaders = computed(() => this.overview()?.usage_leaderboard ?? []);

  async ngOnInit(): Promise<void> {
    await this.monitoring.refreshOverview();
  }

  protected async reload(): Promise<void> {
    await this.monitoring.refreshOverview();
  }

  protected async updatePlan(value: string): Promise<void> {
    this.monitoring.patchFilters({ plan: value || null });
    await this.reload();
  }

  protected async updateAcceptance(value: string): Promise<void> {
    this.monitoring.patchFilters({
      acceptance_status: value ? (value as ManagedStorageAcceptanceStatus) : null,
    });
    await this.reload();
  }

  protected async updateUsage(value: string): Promise<void> {
    this.monitoring.patchFilters({
      usage_state: value ? (value as ManagedStorageUsageState) : null,
    });
    await this.reload();
  }

  protected async updateRetention(value: string): Promise<void> {
    this.monitoring.patchFilters({
      retention_status: value ? (value as ManagedStorageRetentionState) : null,
    });
    await this.reload();
  }

  protected async clearFilters(): Promise<void> {
    this.monitoring.resetFilters();
    await this.reload();
  }

  protected formatBytes(bytes: number | null | undefined): string {
    if (bytes === null || bytes === undefined) {
      return 'Not set';
    }

    if (bytes < 1024) {
      return `${bytes} B`;
    }

    const units = ['KB', 'MB', 'GB', 'TB'];
    let value = bytes;
    let unitIndex = -1;

    while (value >= 1024 && unitIndex < units.length - 1) {
      value /= 1024;
      unitIndex += 1;
    }

    return `${value.toFixed(value >= 10 ? 0 : 1)} ${units[unitIndex]}`;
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

  protected activationLabel(state: ManagedStorageWorkspaceRow['activation_state']): string {
    return state.replaceAll('_', ' ');
  }

  protected activationTone(
    state: ManagedStorageWorkspaceRow['activation_state'],
  ): 'neutral' | 'accent' | 'success' | 'warning' | 'danger' {
    switch (state) {
      case 'active':
      case 'ready':
        return 'success';
      case 'pending_legal':
      case 'awaiting_target':
        return 'warning';
      case 'quota_blocked':
      case 'plan_locked':
        return 'danger';
      default:
        return 'accent';
    }
  }

  protected usageTone(
    state: ManagedStorageWorkspaceRow['managed_storage']['usage_state'],
  ): 'neutral' | 'accent' | 'success' | 'warning' | 'danger' {
    switch (state) {
      case 'healthy':
        return 'success';
      case 'warning':
        return 'warning';
      case 'exhausted':
        return 'danger';
      default:
        return 'accent';
    }
  }

  protected retentionTone(
    state: ManagedStorageWorkspaceRow['managed_storage']['retention_state'],
  ): 'neutral' | 'accent' | 'success' | 'warning' | 'danger' {
    switch (state) {
      case 'healthy':
        return 'success';
      case 'expiring':
      case 'purge_queued':
        return 'warning';
      case 'expired':
      case 'purge_failed':
        return 'danger';
      default:
        return 'accent';
    }
  }
}
