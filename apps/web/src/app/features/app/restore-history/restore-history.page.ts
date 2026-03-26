import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { AuthSessionService } from '../../../core/auth/auth-session.service';
import { WorkspaceRole } from '../../../core/auth/auth.models';
import { getApiErrorMessage } from '../../../core/http/api-error.utils';
import { NotificationService } from '../../../core/notifications/notification.service';
import { WorkspaceResourcesApiService } from '../../../core/resources/workspace-resources.api';
import {
  RestoreJobItem,
  RestoreJobStatus,
} from '../../../core/resources/workspace-resources.models';
import { UiButtonComponent } from '../../../shared/ui/button/ui-button.component';
import { UiPanelComponent } from '../../../shared/ui/panel/ui-panel.component';
import { UiSpinnerComponent } from '../../../shared/ui/spinner/ui-spinner.component';
import { UiStatusBadgeComponent } from '../../../shared/ui/status-badge/ui-status-badge.component';

type StatusFilter = 'all' | RestoreJobStatus;
type DecisionMode = 'approve' | 'reject';

@Component({
  selector: 'app-restore-history-page',
  standalone: true,
  imports: [
    FormsModule,
    RouterLink,
    UiButtonComponent,
    UiPanelComponent,
    UiSpinnerComponent,
    UiStatusBadgeComponent,
  ],
  templateUrl: './restore-history.page.html',
  styleUrl: './restore-history.page.scss',
})
export class RestoreHistoryPageComponent implements OnInit {
  private readonly api = inject(WorkspaceResourcesApiService);
  private readonly notifications = inject(NotificationService);
  private readonly auth = inject(AuthSessionService);

  protected readonly loading = signal(true);
  protected readonly pageError = signal<string | null>(null);
  protected readonly jobs = signal<RestoreJobItem[]>([]);
  protected readonly statusFilter = signal<StatusFilter>('all');
  protected readonly decisionJobId = signal<string | null>(null);
  protected readonly decisionMode = signal<DecisionMode>('approve');
  protected readonly decisionNote = signal('');
  protected readonly deciding = signal(false);

  protected readonly currentWorkspace = this.auth.currentWorkspace;
  protected readonly currentRole = computed<WorkspaceRole | null>(
    () => this.currentWorkspace()?.role ?? null,
  );
  protected readonly canApprove = computed(
    () => this.currentRole() === 'admin' || this.currentRole() === 'owner',
  );
  protected readonly filteredJobs = computed(() => {
    const filter = this.statusFilter();

    if (filter === 'all') {
      return this.jobs();
    }

    return this.jobs().filter((job) => job.status === filter);
  });
  protected readonly requestedCount = computed(
    () => this.jobs().filter((job) => job.status === 'requested').length,
  );
  protected readonly runningCount = computed(
    () => this.jobs().filter((job) => job.status === 'running').length,
  );
  protected readonly succeededCount = computed(
    () => this.jobs().filter((job) => job.status === 'succeeded').length,
  );
  protected readonly filters: Array<{ value: StatusFilter; label: string }> = [
    { value: 'all', label: 'All' },
    { value: 'requested', label: 'Requested' },
    { value: 'approved', label: 'Approved' },
    { value: 'running', label: 'Running' },
    { value: 'succeeded', label: 'Succeeded' },
    { value: 'failed', label: 'Failed' },
    { value: 'rejected', label: 'Rejected' },
  ];

  async ngOnInit(): Promise<void> {
    await this.loadPage();
  }

  protected async reload(): Promise<void> {
    await this.loadPage();
  }

  protected openDecision(job: RestoreJobItem, mode: DecisionMode): void {
    this.decisionJobId.set(job.id);
    this.decisionMode.set(mode);
    this.decisionNote.set(
      mode === 'approve'
        ? 'Approved for an isolated restore window.'
        : 'Rejecting pending restore request.',
    );
  }

  protected cancelDecision(): void {
    this.decisionJobId.set(null);
    this.decisionNote.set('');
  }

  protected async submitDecision(job: RestoreJobItem): Promise<void> {
    if (!this.decisionJobId() || this.decisionJobId() !== job.id) {
      return;
    }

    const note = this.decisionNote().trim();
    if (this.decisionMode() === 'reject' && note.length < 8) {
      this.notifications.warning(
        'Reason required',
        'Rejected restore requests need a useful explanation.',
      );
      return;
    }

    this.deciding.set(true);

    try {
      if (this.decisionMode() === 'approve') {
        await firstValueFrom(this.api.approveRestoreJob(job.id, note || null));
        this.notifications.success(
          'Restore approved',
          `${job.id} is now queued for the assigned agent.`,
        );
      } else {
        await firstValueFrom(this.api.rejectRestoreJob(job.id, note));
        this.notifications.warning(
          'Restore rejected',
          `${job.id} was rejected before agent execution.`,
        );
      }

      await this.loadPage();
      this.cancelDecision();
    } catch (error) {
      this.notifications.danger(
        'Decision failed',
        getApiErrorMessage(error, 'The restore decision could not be saved.'),
      );
    } finally {
      this.deciding.set(false);
    }
  }

  protected formatTimestamp(value: string | null): string {
    if (!value) {
      return 'Not available';
    }

    return new Intl.DateTimeFormat('en', {
      dateStyle: 'medium',
      timeStyle: 'short',
    }).format(new Date(value));
  }

  protected progressLabel(job: RestoreJobItem): string {
    return `${job.progress_percentage}%`;
  }

  protected statusTone(
    status: RestoreJobStatus,
  ): 'accent' | 'success' | 'warning' | 'danger' {
    switch (status) {
      case 'approved':
      case 'running':
        return 'accent';
      case 'succeeded':
        return 'success';
      case 'requested':
        return 'warning';
      case 'failed':
      case 'rejected':
        return 'danger';
    }
  }

  protected actorLabel(job: RestoreJobItem): string {
    if (job.approved_by) {
      return `Approved by ${job.approved_by.name}`;
    }

    if (job.rejected_by) {
      return `Rejected by ${job.rejected_by.name}`;
    }

    return `Requested by ${job.requested_by?.name ?? 'Unknown operator'}`;
  }

  protected isDecisionOpen(jobId: string, mode: DecisionMode): boolean {
    return this.decisionJobId() === jobId && this.decisionMode() === mode;
  }

  private async loadPage(): Promise<void> {
    this.loading.set(true);
    this.pageError.set(null);

    try {
      const response = await firstValueFrom(this.api.listRestoreJobs({ limit: 40 }));
      this.jobs.set(response.data.restore_jobs);
    } catch (error) {
      this.pageError.set(
        getApiErrorMessage(error, 'The restore history could not be loaded.'),
      );
    } finally {
      this.loading.set(false);
    }
  }
}
