import { Component, OnInit, computed, inject } from '@angular/core';
import { AdminMonitoringService } from '../../../core/admin/admin-monitoring.service';
import {
  ManagedStorageAcceptanceStatus,
  ManagedStorageWorkspaceRow,
} from '../../../core/admin/admin-monitoring.models';
import { UiButtonComponent } from '../../../shared/ui/button/ui-button.component';
import { UiPanelComponent } from '../../../shared/ui/panel/ui-panel.component';
import { UiSkeletonComponent } from '../../../shared/ui/skeleton/ui-skeleton.component';
import { UiStatusBadgeComponent } from '../../../shared/ui/status-badge/ui-status-badge.component';

@Component({
  selector: 'app-managed-storage-compliance-page',
  standalone: true,
  imports: [UiButtonComponent, UiPanelComponent, UiSkeletonComponent, UiStatusBadgeComponent],
  templateUrl: './managed-storage-compliance.page.html',
  styleUrl: './managed-storage-compliance.page.scss',
})
export class ManagedStorageCompliancePageComponent implements OnInit {
  private readonly monitoring = inject(AdminMonitoringService);

  protected readonly filters = this.monitoring.filters;
  protected readonly summary = this.monitoring.acceptanceSummary;
  protected readonly loading = computed(
    () =>
      this.monitoring.acceptanceLoading() ||
      this.monitoring.auditLoading() ||
      this.monitoring.workspaceLoading(),
  );
  protected readonly error = computed(
    () =>
      this.monitoring.acceptanceError() ||
      this.monitoring.auditError() ||
      this.monitoring.workspaceError(),
  );
  protected readonly audit = this.monitoring.auditSummary;
  protected readonly workspaces = computed(() => this.monitoring.workspaces()?.workspaces ?? []);

  async ngOnInit(): Promise<void> {
    await Promise.all([this.monitoring.refreshCompliance(), this.monitoring.refreshWorkspaces()]);
  }

  protected async reload(): Promise<void> {
    await Promise.all([this.monitoring.refreshCompliance(), this.monitoring.refreshWorkspaces()]);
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

  protected async updateDays(value: string): Promise<void> {
    this.monitoring.patchFilters({ days: Math.max(Number(value) || 30, 1) });
    await this.reload();
  }

  protected async clearFilters(): Promise<void> {
    this.monitoring.resetFilters();
    await this.reload();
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

  protected legalTone(
    state: ManagedStorageWorkspaceRow['legal']['status'],
  ): 'neutral' | 'accent' | 'success' | 'warning' | 'danger' {
    switch (state) {
      case 'accepted':
        return 'success';
      case 'pending':
        return 'warning';
      case 'missing':
        return 'danger';
      default:
        return 'accent';
    }
  }
}
