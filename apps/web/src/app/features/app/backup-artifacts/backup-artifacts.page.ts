import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { AuthSessionService } from '../../../core/auth/auth-session.service';
import { WorkspaceRole } from '../../../core/auth/auth.models';
import { getApiErrorMessage, getValidationErrors } from '../../../core/http/api-error.utils';
import { NotificationService } from '../../../core/notifications/notification.service';
import { WorkspaceResourcesApiService } from '../../../core/resources/workspace-resources.api';
import {
  AgentItem,
  BackupArtifactItem,
  RestoreJobItem,
  RestoreJobPayload,
} from '../../../core/resources/workspace-resources.models';
import { WorkspaceSubscriptionSummaryService } from '../../../core/subscription/workspace-subscription-summary.service';
import { UiButtonComponent } from '../../../shared/ui/button/ui-button.component';
import { UiPanelComponent } from '../../../shared/ui/panel/ui-panel.component';
import { UiSkeletonComponent } from '../../../shared/ui/skeleton/ui-skeleton.component';
import { UiStatusBadgeComponent } from '../../../shared/ui/status-badge/ui-status-badge.component';

@Component({
  selector: 'app-backup-artifacts-page',
  standalone: true,
  imports: [
    ReactiveFormsModule,
    RouterLink,
    UiButtonComponent,
    UiPanelComponent,
    UiSkeletonComponent,
    UiStatusBadgeComponent,
  ],
  templateUrl: './backup-artifacts.page.html',
  styleUrl: './backup-artifacts.page.scss',
})
export class BackupArtifactsPageComponent implements OnInit {
  private readonly formBuilder = inject(FormBuilder);
  private readonly api = inject(WorkspaceResourcesApiService);
  private readonly notifications = inject(NotificationService);
  private readonly auth = inject(AuthSessionService);
  private readonly subscriptionSummary = inject(WorkspaceSubscriptionSummaryService);

  protected readonly loading = signal(true);
  protected readonly submitting = signal(false);
  protected readonly pageError = signal<string | null>(null);
  protected readonly formError = signal<string | null>(null);
  protected readonly validationErrors = signal<Record<string, string[]>>({});
  protected readonly artifacts = signal<BackupArtifactItem[]>([]);
  protected readonly agents = signal<AgentItem[]>([]);
  protected readonly pendingRestores = signal<RestoreJobItem[]>([]);
  protected readonly selectedArtifactId = signal<string | null>(null);
  protected readonly formOpen = signal(false);

  protected readonly currentWorkspace = this.auth.currentWorkspace;
  protected readonly managedStorage = this.subscriptionSummary.managedStorage;
  protected readonly currentRole = computed<WorkspaceRole | null>(
    () => this.currentWorkspace()?.role ?? null,
  );
  protected readonly canRequestRestore = computed(
    () => this.currentRole() !== 'viewer' && this.agents().length > 0,
  );
  protected readonly selectedArtifact = computed(
    () => this.artifacts().find((artifact) => artifact.id === this.selectedArtifactId()) ?? null,
  );
  protected readonly artifactCount = computed(() => this.artifacts().length);
  protected readonly managedArtifactCount = computed(
    () => this.artifacts().filter((artifact) => this.isPlatformManagedArtifact(artifact)).length,
  );
  protected readonly encryptedArtifactCount = computed(
    () => this.artifacts().filter((artifact) => !!artifact.encryption_version).length,
  );
  protected readonly expiringArtifactCount = computed(
    () => this.artifacts().filter((artifact) => this.expiresSoon(artifact)).length,
  );
  protected readonly scheduledDeletionCount = computed(
    () => this.artifacts().filter((artifact) => this.isScheduledForDeletion(artifact)).length,
  );
  protected readonly pendingApprovalCount = computed(
    () => this.pendingRestores().filter((job) => job.status === 'requested').length,
  );

  protected readonly form = this.formBuilder.nonNullable.group({
    backup_artifact_id: ['', [Validators.required]],
    agent_id: [0, [Validators.required, Validators.min(1)]],
    target_name: ['', [Validators.required, Validators.minLength(3)]],
    target_host: ['', [Validators.required]],
    target_port: [5432, [Validators.required, Validators.min(1), Validators.max(65535)]],
    target_database: [
      '',
      [Validators.required, Validators.pattern(/^[A-Za-z0-9_][A-Za-z0-9_-]{0,62}$/)],
    ],
    maintenance_database: ['postgres'],
    target_username: ['', [Validators.required]],
    target_password: ['', [Validators.required]],
    target_ssl_mode: ['prefer'],
    request_note: [''],
    confirm_fresh_database: [false, [Validators.requiredTrue]],
  });

  async ngOnInit(): Promise<void> {
    await Promise.all([this.loadPage(), this.subscriptionSummary.refresh()]);
  }

  protected async reload(): Promise<void> {
    await Promise.all([this.loadPage(), this.subscriptionSummary.refresh()]);
  }

  protected openRequest(artifact: BackupArtifactItem): void {
    const driver = this.artifactDriver(artifact);
    const baseDatabase = this.artifactDatabaseName(artifact);
    const suggestedDatabase =
      this.sanitizeDatabaseName(`${baseDatabase}_restore`) || 'fresh_restore_target';

    this.selectedArtifactId.set(artifact.id);
    this.formOpen.set(true);
    this.form.reset({
      backup_artifact_id: artifact.id,
      agent_id: this.agents()[0]?.internal_id ?? 0,
      target_name: `${artifact.name} fresh restore`,
      target_host: '',
      target_port: driver === 'mysql' ? 3306 : 5432,
      target_database: suggestedDatabase,
      maintenance_database: driver === 'mysql' ? 'mysql' : 'postgres',
      target_username: '',
      target_password: '',
      target_ssl_mode: 'prefer',
      request_note:
        'Approval required. Create a fresh isolated database only. No production overwrite.',
      confirm_fresh_database: false,
    });
    this.form.markAsPristine();
    this.formError.set(null);
    this.validationErrors.set({});
  }

  protected closeRequest(): void {
    this.formOpen.set(false);
    this.selectedArtifactId.set(null);
    this.formError.set(null);
    this.validationErrors.set({});
  }

  protected async submit(): Promise<void> {
    if (this.form.invalid || !this.selectedArtifact() || !this.canRequestRestore()) {
      this.form.markAllAsTouched();
      return;
    }

    this.submitting.set(true);
    this.formError.set(null);
    this.validationErrors.set({});

    try {
      const payload: RestoreJobPayload = {
        backup_artifact_id: this.form.controls.backup_artifact_id.getRawValue(),
        agent_id: this.form.controls.agent_id.getRawValue(),
        target_name: this.form.controls.target_name.getRawValue().trim(),
        target_host: this.form.controls.target_host.getRawValue().trim(),
        target_port: this.form.controls.target_port.getRawValue(),
        target_database: this.form.controls.target_database.getRawValue().trim(),
        maintenance_database: this.form.controls.maintenance_database.getRawValue().trim() || null,
        target_username: this.form.controls.target_username.getRawValue().trim(),
        target_password: this.form.controls.target_password.getRawValue(),
        target_ssl_mode: this.form.controls.target_ssl_mode.getRawValue().trim() || null,
        request_note: this.form.controls.request_note.getRawValue().trim() || null,
        confirm_fresh_database: true,
      };

      const response = await firstValueFrom(this.api.createRestoreJob(payload));

      this.notifications.success(
        'Restore request submitted',
        `${response.data.restore_job.id} is now waiting for approval.`,
      );

      await this.loadPage();
      this.closeRequest();
    } catch (error) {
      this.formError.set(
        getApiErrorMessage(error, 'The restore request could not be submitted right now.'),
      );
      this.validationErrors.set(getValidationErrors(error));
    } finally {
      this.submitting.set(false);
    }
  }

  protected fieldError(
    field:
      | 'agent_id'
      | 'target_name'
      | 'target_host'
      | 'target_port'
      | 'target_database'
      | 'target_username'
      | 'target_password'
      | 'confirm_fresh_database',
  ): string | null {
    const control = this.form.controls[field];

    if (!control.touched && !control.dirty) {
      return this.validationErrors()[field]?.[0] ?? null;
    }

    if (control.hasError('required')) {
      return 'This field is required.';
    }

    if (control.hasError('requiredTrue')) {
      return 'You must confirm the fresh-database safety guard.';
    }

    if (control.hasError('minlength')) {
      return 'Use at least 3 characters.';
    }

    if (control.hasError('min') || control.hasError('max')) {
      return 'Choose a valid network port.';
    }

    if (control.hasError('pattern')) {
      return 'Use a safe database identifier with letters, numbers, underscores, or dashes.';
    }

    return this.validationErrors()[field]?.[0] ?? null;
  }

  protected artifactDriver(artifact: BackupArtifactItem): 'postgres' | 'mysql' {
    const driver = String(artifact.metadata['database_driver'] ?? 'postgres').toLowerCase();

    return driver === 'mysql' ? 'mysql' : 'postgres';
  }

  protected artifactDatabaseName(artifact: BackupArtifactItem): string {
    const value = String(artifact.metadata['database_name'] ?? artifact.name);

    return this.sanitizeDatabaseName(value) || 'restore_target';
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

  protected shortChecksum(checksum: string): string {
    if (checksum.length <= 16) {
      return checksum;
    }

    return `${checksum.slice(0, 8)}...${checksum.slice(-8)}`;
  }

  protected artifactTone(artifact: BackupArtifactItem): 'accent' | 'success' | 'warning' {
    if (artifact.encryption_version) {
      return 'success';
    }

    if (artifact.compression_algorithm) {
      return 'accent';
    }

    return 'warning';
  }

  protected isPlatformManagedArtifact(artifact: BackupArtifactItem): boolean {
    return (
      artifact.storage_mode === 'platform_managed' || artifact.storage_source === 'platform_managed'
    );
  }

  protected storageOwnershipLabel(artifact: BackupArtifactItem): string {
    return this.isPlatformManagedArtifact(artifact) ? 'Platform-managed' : 'Customer-managed';
  }

  protected storageOwnershipTone(artifact: BackupArtifactItem): 'neutral' | 'accent' | 'warning' {
    return this.isPlatformManagedArtifact(artifact) ? 'accent' : 'warning';
  }

  protected expiresSoon(artifact: BackupArtifactItem): boolean {
    if (!artifact.retention_expires_at || this.isScheduledForDeletion(artifact)) {
      return false;
    }

    const expiry = new Date(artifact.retention_expires_at).getTime();
    const remaining = expiry - Date.now();

    return remaining > 0 && remaining <= 7 * 24 * 60 * 60 * 1000;
  }

  protected isScheduledForDeletion(artifact: BackupArtifactItem): boolean {
    return Boolean(artifact.purge_scheduled_at || artifact.deleted_at);
  }

  protected retentionLabel(artifact: BackupArtifactItem): string {
    if (artifact.deleted_at) {
      return 'Deleted';
    }

    if (artifact.purge_scheduled_at) {
      return 'Scheduled for deletion';
    }

    if (this.expiresSoon(artifact)) {
      return 'Expires soon';
    }

    return 'Retained';
  }

  protected retentionSummary(artifact: BackupArtifactItem): string {
    if (artifact.deleted_at) {
      return `Deleted ${this.formatTimestamp(artifact.deleted_at)}.`;
    }

    if (artifact.purge_scheduled_at) {
      return `Purge scheduled ${this.formatTimestamp(artifact.purge_scheduled_at)}.`;
    }

    if (artifact.retention_expires_at) {
      return `Retention expires ${this.formatTimestamp(artifact.retention_expires_at)}.`;
    }

    return 'Retention schedule unavailable.';
  }

  private async loadPage(): Promise<void> {
    this.loading.set(true);
    this.pageError.set(null);

    try {
      const [artifactsResponse, agentsResponse, pendingRestoresResponse] = await Promise.all([
        firstValueFrom(this.api.listBackupArtifacts({ limit: 24 })),
        firstValueFrom(this.api.listAgents()),
        firstValueFrom(this.api.listRestoreJobs({ limit: 8, status: 'requested' })),
      ]);

      this.artifacts.set(artifactsResponse.data.backup_artifacts);
      this.agents.set(agentsResponse.data.agents);
      this.pendingRestores.set(pendingRestoresResponse.data.restore_jobs);
    } catch (error) {
      this.pageError.set(
        getApiErrorMessage(error, 'The backup artifact inventory could not be loaded.'),
      );
    } finally {
      this.loading.set(false);
    }
  }

  private sanitizeDatabaseName(value: string): string {
    return value
      .toLowerCase()
      .replace(/[^a-z0-9_-]+/g, '_')
      .replace(/^_+/, '')
      .slice(0, 63);
  }
}
