import { Component, OnInit, computed, inject } from '@angular/core';
import { AdminMonitoringService } from '../../../core/admin/admin-monitoring.service';
import {
  ManagedStorageRetentionState,
  ManagedStorageWorkspaceRow,
} from '../../../core/admin/admin-monitoring.models';
import { UiButtonComponent } from '../../../shared/ui/button/ui-button.component';
import { UiPanelComponent } from '../../../shared/ui/panel/ui-panel.component';
import { UiSkeletonComponent } from '../../../shared/ui/skeleton/ui-skeleton.component';
import { UiStatusBadgeComponent } from '../../../shared/ui/status-badge/ui-status-badge.component';

@Component({
  selector: 'app-managed-storage-retention-page',
  standalone: true,
  imports: [UiButtonComponent, UiPanelComponent, UiSkeletonComponent, UiStatusBadgeComponent],
  templateUrl: './managed-storage-retention.page.html',
  styleUrl: './managed-storage-retention.page.scss',
})
export class ManagedStorageRetentionPageComponent implements OnInit {
  private readonly monitoring = inject(AdminMonitoringService);

  protected readonly filters = this.monitoring.filters;
  protected readonly expiring = this.monitoring.expiringArtifacts;
  protected readonly purge = this.monitoring.purgeQueue;
  protected readonly workspaces = computed(() => this.monitoring.workspaces()?.workspaces ?? []);
  protected readonly loading = computed(
    () =>
      this.monitoring.expiringLoading() ||
      this.monitoring.purgeLoading() ||
      this.monitoring.workspaceLoading(),
  );
  protected readonly error = computed(
    () =>
      this.monitoring.expiringError() ||
      this.monitoring.purgeError() ||
      this.monitoring.workspaceError(),
  );

  async ngOnInit(): Promise<void> {
    await Promise.all([this.monitoring.refreshRetention(), this.monitoring.refreshWorkspaces()]);
  }

  protected async reload(): Promise<void> {
    await Promise.all([this.monitoring.refreshRetention(), this.monitoring.refreshWorkspaces()]);
  }

  protected async updatePlan(value: string): Promise<void> {
    this.monitoring.patchFilters({ plan: value || null });
    await this.reload();
  }

  protected async updateRetention(value: string): Promise<void> {
    this.monitoring.patchFilters({
      retention_status: value ? (value as ManagedStorageRetentionState) : null,
    });
    await this.reload();
  }

  protected async updateWindowDays(value: string): Promise<void> {
    this.monitoring.patchFilters({ window_days: Math.max(Number(value) || 14, 1) });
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
