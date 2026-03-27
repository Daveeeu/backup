import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { takeUntilDestroyed, toSignal } from '@angular/core/rxjs-interop';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { firstValueFrom, startWith } from 'rxjs';
import {
  getApiErrorMeta,
  getApiErrorMessage,
  getValidationErrors,
  isWorkspaceFeatureConsentRequired,
  isWorkspaceFeatureUnavailable,
  isWorkspaceLimitExceeded,
} from '../../../core/http/api-error.utils';
import { NotificationService } from '../../../core/notifications/notification.service';
import { WorkspaceResourcesApiService } from '../../../core/resources/workspace-resources.api';
import {
  AgentItem,
  AgentStatus,
  BackupJobItem,
  BackupJobStatus,
  BackupPolicy,
  BackupPolicyPayload,
  BackupScheduleType,
  DatabaseConnectionItem,
  StorageMode,
  StorageTarget,
} from '../../../core/resources/workspace-resources.models';
import { WorkspaceStorageModeService } from '../../../core/storage/workspace-storage-mode.service';
import { WorkspaceSubscriptionSummaryService } from '../../../core/subscription/workspace-subscription-summary.service';
import { UiButtonComponent } from '../../../shared/ui/button/ui-button.component';
import { UiPanelComponent } from '../../../shared/ui/panel/ui-panel.component';
import { UiSkeletonComponent } from '../../../shared/ui/skeleton/ui-skeleton.component';
import { UiStatusBadgeComponent } from '../../../shared/ui/status-badge/ui-status-badge.component';

@Component({
  selector: 'app-backup-policies-page',
  standalone: true,
  imports: [
    ReactiveFormsModule,
    RouterLink,
    UiButtonComponent,
    UiPanelComponent,
    UiSkeletonComponent,
    UiStatusBadgeComponent,
  ],
  templateUrl: './backup-policies.page.html',
  styleUrl: './backup-policies.page.scss',
})
export class BackupPoliciesPageComponent implements OnInit {
  private readonly formBuilder = inject(FormBuilder);
  private readonly api = inject(WorkspaceResourcesApiService);
  private readonly notifications = inject(NotificationService);
  private readonly subscriptionSummary = inject(WorkspaceSubscriptionSummaryService);
  private readonly workspaceStorageModes = inject(WorkspaceStorageModeService);

  protected readonly loading = signal(true);
  protected readonly saving = signal(false);
  protected readonly deletingId = signal<number | null>(null);
  protected readonly runningPolicyId = signal<number | null>(null);
  protected readonly pageError = signal<string | null>(null);
  protected readonly formError = signal<string | null>(null);
  protected readonly validationErrors = signal<Record<string, string[]>>({});
  protected readonly policies = signal<BackupPolicy[]>([]);
  protected readonly jobs = signal<BackupJobItem[]>([]);
  protected readonly agents = signal<AgentItem[]>([]);
  protected readonly databaseConnections = signal<DatabaseConnectionItem[]>([]);
  protected readonly storageTargets = signal<StorageTarget[]>([]);
  protected readonly editingId = signal<number | null>(null);
  protected readonly panelOpen = signal(true);

  protected readonly scheduleOptions: Array<{
    value: BackupScheduleType;
    label: string;
    summary: string;
  }> = [
    {
      value: 'manual',
      label: 'Manual',
      summary: 'Operator-triggered runs only',
    },
    {
      value: 'cron',
      label: 'Cron',
      summary: 'Queued automatically from the scheduler',
    },
  ];

  protected readonly form = this.formBuilder.nonNullable.group({
    name: ['', [Validators.required, Validators.minLength(2)]],
    agent_id: [0, [Validators.required, Validators.min(1)]],
    database_connection_id: [0, [Validators.required, Validators.min(1)]],
    storage_mode: ['customer_managed' as StorageMode, [Validators.required]],
    storage_target_id: [0, [Validators.required, Validators.min(1)]],
    backup_type: ['full' as const, [Validators.required]],
    schedule_type: ['manual' as BackupScheduleType, [Validators.required]],
    cron_expression: [''],
    retention_days: [7, [Validators.required, Validators.min(1), Validators.max(3650)]],
    compression_enabled: [true],
    encryption_enabled: [false],
    is_active: [true],
  });

  private readonly scheduleType = toSignal(
    this.form.controls.schedule_type.valueChanges.pipe(
      startWith(this.form.controls.schedule_type.getRawValue()),
    ),
    { initialValue: this.form.controls.schedule_type.getRawValue() },
  );
  private readonly activeToggle = toSignal(
    this.form.controls.is_active.valueChanges.pipe(
      startWith(this.form.controls.is_active.getRawValue()),
    ),
    { initialValue: this.form.controls.is_active.getRawValue() },
  );
  private readonly retentionDays = toSignal(
    this.form.controls.retention_days.valueChanges.pipe(
      startWith(this.form.controls.retention_days.getRawValue()),
    ),
    { initialValue: this.form.controls.retention_days.getRawValue() },
  );
  private readonly storageMode = toSignal(
    this.form.controls.storage_mode.valueChanges.pipe(
      startWith(this.form.controls.storage_mode.getRawValue()),
    ),
    { initialValue: this.form.controls.storage_mode.getRawValue() },
  );
  private readonly storageTargetId = toSignal(
    this.form.controls.storage_target_id.valueChanges.pipe(
      startWith(this.form.controls.storage_target_id.getRawValue()),
    ),
    { initialValue: this.form.controls.storage_target_id.getRawValue() },
  );

  protected readonly requiresCron = computed(() => this.scheduleType() === 'cron');
  protected readonly isEditing = computed(() => this.editingId() !== null);
  protected readonly selectedPolicy = computed(
    () => this.policies().find((item) => item.id === this.editingId()) ?? null,
  );
  protected readonly canCreatePolicies = computed(
    () =>
      this.agents().length > 0 &&
      this.databaseConnections().length > 0 &&
      this.storageTargets().length > 0,
  );
  protected readonly activePolicyCount = computed(
    () => this.policies().filter((policy) => policy.is_active).length,
  );
  protected readonly runningJobCount = computed(
    () =>
      this.jobs().filter((job) => ['pending', 'dispatched', 'running'].includes(job.status)).length,
  );
  protected readonly protectedSourceCount = computed(
    () =>
      new Set(
        this.policies()
          .map((policy) => policy.database_connection?.id)
          .filter((id): id is number => id !== undefined),
      ).size,
  );
  protected readonly activePolicyMetric = computed(() =>
    this.subscriptionSummary.metric('active_backup_policies'),
  );
  protected readonly retentionMetric = computed(() =>
    this.subscriptionSummary.metric('artifact_retention_days'),
  );
  protected readonly plan = this.subscriptionSummary.plan;
  protected readonly managedStorage = this.subscriptionSummary.managedStorage;
  protected readonly storageModeAvailability = this.workspaceStorageModes.availability;
  protected readonly storageModeLoading = this.workspaceStorageModes.loading;
  protected readonly defaultStorageMode = this.workspaceStorageModes.defaultStorageMode;
  protected readonly customerManagedOption = this.workspaceStorageModes.customerManaged;
  protected readonly platformManagedOption = this.workspaceStorageModes.platformManaged;
  protected readonly retentionLimit = computed(() => this.retentionMetric()?.limit ?? 3650);
  protected readonly managedStorageReservedBytes = computed(
    () => this.managedStorage()?.reserved_bytes ?? 0,
  );
  protected readonly managedStorageQuotaExhausted = computed(() => {
    const managed = this.managedStorage();

    return !!managed?.ready && (managed.remaining_bytes ?? 1) <= 0;
  });
  protected readonly managedStorageNearQuota = computed(() => {
    const managed = this.managedStorage();

    if (!managed?.ready) {
      return false;
    }

    const quotaBytes = managed.quota_bytes ?? 0;
    const warningThreshold =
      quotaBytes > 0
        ? Math.min(
            5 * 1024 * 1024 * 1024,
            Math.max(Math.floor(quotaBytes * 0.2), 256 * 1024 * 1024),
          )
        : 5 * 1024 * 1024 * 1024;

    return (
      (managed.usage_percentage ?? 0) >= 80 ||
      (managed.remaining_bytes ?? Number.MAX_SAFE_INTEGER) <= warningThreshold
    );
  });
  protected readonly selectedStorageTarget = computed(
    () => this.storageTargets().find((target) => target.id === this.storageTargetId()) ?? null,
  );
  protected readonly customerManagedTargets = computed(() =>
    this.storageTargets().filter((target) => !target.is_platform_managed),
  );
  protected readonly platformManagedTargets = computed(() =>
    this.storageTargets().filter((target) => target.is_platform_managed),
  );
  protected readonly availableStorageTargets = computed(() =>
    this.storageMode() === 'platform_managed'
      ? this.platformManagedTargets()
      : this.customerManagedTargets(),
  );
  protected readonly selectedTargetMatchesMode = computed(() =>
    this.availableStorageTargets().some((target) => target.id === this.storageTargetId()),
  );
  protected readonly activePolicyCreateBlocked = computed(() => {
    const metric = this.activePolicyMetric();

    if (!metric?.reached || !this.activeToggle()) {
      return false;
    }

    return !(this.isEditing() && this.selectedPolicy()?.is_active);
  });
  protected readonly retentionLimitExceeded = computed(
    () => Number(this.retentionDays()) > this.retentionLimit(),
  );
  protected readonly storageModeSelectionBlocked = computed(() => {
    if (this.storageMode() === 'platform_managed') {
      return (
        !(this.platformManagedOption()?.eligible ?? false) ||
        !this.selectedTargetMatchesMode() ||
        this.managedStorageQuotaExhausted()
      );
    }

    return this.availableStorageTargets().length === 0 || !this.selectedTargetMatchesMode();
  });

  constructor() {
    this.form.controls.schedule_type.valueChanges
      .pipe(takeUntilDestroyed())
      .subscribe(() => this.applyScheduleValidators());
    this.form.controls.storage_mode.valueChanges
      .pipe(takeUntilDestroyed())
      .subscribe(() => this.syncStorageTargetForMode());
  }

  async ngOnInit(): Promise<void> {
    this.applyScheduleValidators();
    await this.loadPage();
    this.openCreate();
  }

  protected async reload(): Promise<void> {
    await this.loadPage();
  }

  protected openCreate(): void {
    this.editingId.set(null);
    this.panelOpen.set(true);
    this.form.reset({
      name: '',
      agent_id: this.agents()[0]?.internal_id ?? 0,
      database_connection_id: this.databaseConnections()[0]?.id ?? 0,
      storage_mode: this.preferredStorageMode(),
      storage_target_id: 0,
      backup_type: 'full',
      schedule_type: 'manual',
      cron_expression: '',
      retention_days: Math.min(7, this.retentionLimit()),
      compression_enabled: true,
      encryption_enabled: false,
      is_active: true,
    });
    this.form.markAsPristine();
    this.validationErrors.set({});
    this.formError.set(null);
    this.applyScheduleValidators();
    this.syncStorageTargetForMode();
  }

  protected openEdit(policy: BackupPolicy): void {
    this.editingId.set(policy.id);
    this.panelOpen.set(true);
    this.form.reset({
      name: policy.name,
      agent_id: policy.agent?.id ?? 0,
      database_connection_id: policy.database_connection?.id ?? 0,
      storage_mode:
        policy.storage_mode ??
        (policy.storage_target?.is_platform_managed ? 'platform_managed' : 'customer_managed'),
      storage_target_id: policy.storage_target?.id ?? 0,
      backup_type: policy.backup_type,
      schedule_type: policy.schedule_type,
      cron_expression: policy.cron_expression ?? '',
      retention_days: policy.retention_days,
      compression_enabled: policy.compression_enabled,
      encryption_enabled: policy.encryption_enabled,
      is_active: policy.is_active,
    });
    this.form.markAsPristine();
    this.validationErrors.set({});
    this.formError.set(null);
    this.applyScheduleValidators();
    this.syncStorageTargetForMode();
  }

  protected closePanel(): void {
    this.panelOpen.set(false);
    this.formError.set(null);
    this.validationErrors.set({});
  }

  protected async submit(): Promise<void> {
    if (this.form.invalid || !this.canCreatePolicies()) {
      this.form.markAllAsTouched();
      return;
    }

    if (this.activePolicyCreateBlocked()) {
      this.formError.set(this.activePolicyLimitMessage());
      return;
    }

    if (this.retentionLimitExceeded()) {
      this.formError.set(this.retentionLimitMessage());
      this.validationErrors.set({
        retention_days: [this.retentionLimitMessage()],
      });
      return;
    }

    if (this.storageModeSelectionBlocked()) {
      this.formError.set(this.storageModeGuardrailMessage());
      this.validationErrors.set({
        storage_mode: [this.storageModeGuardrailMessage()],
        storage_target_id: [this.storageModeGuardrailMessage()],
      });
      return;
    }

    this.saving.set(true);
    this.formError.set(null);
    this.validationErrors.set({});

    try {
      const payload = this.toPayload();

      if (this.isEditing()) {
        await firstValueFrom(this.api.updateBackupPolicy(this.editingId() as number, payload));
        this.notifications.success(
          'Policy updated',
          'The orchestration rule is ready for the next backup dispatch.',
        );
      } else {
        await firstValueFrom(this.api.createBackupPolicy(payload));
        this.notifications.success(
          'Policy created',
          'The workspace now has an agent-bound backup rule.',
        );
      }

      await this.loadPage();
      this.openCreate();
      this.panelOpen.set(false);
    } catch (error) {
      if (
        isWorkspaceLimitExceeded(error) ||
        isWorkspaceFeatureUnavailable(error) ||
        isWorkspaceFeatureConsentRequired(error)
      ) {
        await this.subscriptionSummary.refresh();
      }

      this.formError.set(
        getApiErrorMessage(error, 'The backup policy could not be saved right now.'),
      );
      this.validationErrors.set(getValidationErrors(error));
    } finally {
      this.saving.set(false);
    }
  }

  protected async runPolicy(policy: BackupPolicy): Promise<void> {
    if (this.policyRunBlocked(policy)) {
      this.notifications.danger('Run blocked', this.policyRunBlockedMessage(policy));
      return;
    }

    this.runningPolicyId.set(policy.id);

    try {
      await firstValueFrom(this.api.runBackupPolicy(policy.id));
      this.notifications.success(
        'Backup queued',
        `${policy.name} was queued for ${policy.agent?.name ?? 'the selected agent'}.`,
      );
      await this.loadPage();
    } catch (error) {
      if (
        isWorkspaceLimitExceeded(error) ||
        isWorkspaceFeatureUnavailable(error) ||
        isWorkspaceFeatureConsentRequired(error)
      ) {
        await Promise.all([
          this.subscriptionSummary.refresh(),
          this.workspaceStorageModes.refresh(),
        ]);
      }

      this.notifications.danger('Run failed', this.runPolicyErrorMessage(error));
    } finally {
      this.runningPolicyId.set(null);
    }
  }

  protected async deletePolicy(policy: BackupPolicy): Promise<void> {
    if (!globalThis.confirm(`Delete "${policy.name}" from this workspace?`)) {
      return;
    }

    this.deletingId.set(policy.id);

    try {
      await firstValueFrom(this.api.deleteBackupPolicy(policy.id));
      this.notifications.success(
        'Policy deleted',
        'The orchestration rule was removed from this workspace.',
      );
      await this.loadPage();

      if (this.editingId() === policy.id) {
        this.openCreate();
      }
    } catch (error) {
      this.notifications.danger(
        'Delete failed',
        getApiErrorMessage(error, 'The backup policy could not be deleted.'),
      );
    } finally {
      this.deletingId.set(null);
    }
  }

  protected fieldError(
    field:
      | 'name'
      | 'agent_id'
      | 'database_connection_id'
      | 'storage_mode'
      | 'storage_target_id'
      | 'cron_expression'
      | 'retention_days',
  ): string | null {
    const control = this.form.controls[field];

    if (!control.touched && !control.dirty) {
      return this.validationErrors()[field]?.[0] ?? null;
    }

    if (control.hasError('required')) {
      return 'This field is required.';
    }

    if (control.hasError('minlength')) {
      return 'Use at least 2 characters.';
    }

    if (control.hasError('min') || control.hasError('max')) {
      return field === 'retention_days'
        ? 'Use a retention window between 1 and 3650 days.'
        : 'Choose a valid workspace resource.';
    }

    if (
      (field === 'storage_mode' || field === 'storage_target_id') &&
      this.storageModeSelectionBlocked()
    ) {
      return this.storageModeGuardrailMessage();
    }

    if (field === 'retention_days' && this.retentionLimitExceeded()) {
      return this.retentionLimitMessage();
    }

    return this.validationErrors()[field]?.[0] ?? null;
  }

  protected selectedAgentName(agentId: number): string {
    return this.agents().find((agent) => agent.internal_id === agentId)?.name ?? 'Unknown';
  }

  protected selectedDatabaseName(databaseConnectionId: number): string {
    return (
      this.databaseConnections().find((item) => item.id === databaseConnectionId)?.name ?? 'Unknown'
    );
  }

  protected selectedStorageName(storageTargetId: number): string {
    return this.storageTargets().find((item) => item.id === storageTargetId)?.name ?? 'Unknown';
  }

  protected storageOptionLabel(target: StorageTarget): string {
    const source = target.is_platform_managed ? 'platform-managed' : 'user-provided';

    return `${target.name} · ${target.provider} · ${source}`;
  }

  protected storageModeOptionDisabled(storageMode: StorageMode): boolean {
    if (storageMode === 'platform_managed') {
      return !(this.platformManagedOption()?.eligible ?? false);
    }

    return false;
  }

  protected storageModeSummary(storageMode: StorageMode): string {
    if (storageMode === 'platform_managed') {
      return 'Store backup artifacts on platform-managed infrastructure with quota and retention enforcement.';
    }

    return 'Store backup artifacts in a workspace-owned S3 or MinIO compatible target.';
  }

  protected policyStateTone(policy: BackupPolicy): 'success' | 'warning' {
    return policy.is_active ? 'success' : 'warning';
  }

  protected scheduleTone(scheduleType: BackupScheduleType): 'accent' | 'neutral' {
    return scheduleType === 'cron' ? 'accent' : 'neutral';
  }

  protected agentTone(status: AgentStatus): 'success' | 'warning' | 'danger' {
    switch (status) {
      case 'active':
        return 'success';
      case 'pending':
      case 'offline':
        return 'warning';
      case 'revoked':
        return 'danger';
    }
  }

  protected jobTone(
    status: BackupJobStatus,
  ): 'neutral' | 'accent' | 'success' | 'warning' | 'danger' {
    switch (status) {
      case 'pending':
        return 'neutral';
      case 'dispatched':
      case 'running':
        return 'accent';
      case 'succeeded':
        return 'success';
      case 'failed':
      case 'cancelled':
        return 'danger';
    }
  }

  protected formatTimestamp(value: string | null): string {
    if (!value) {
      return 'Not available yet';
    }

    return new Intl.DateTimeFormat('en', {
      month: 'short',
      day: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    }).format(new Date(value));
  }

  protected jobSummary(job: BackupJobItem): string {
    const artifactKey = job.result?.['artifact_key'];

    if (typeof artifactKey === 'string' && artifactKey.length > 0) {
      return artifactKey;
    }

    if (job.error_message) {
      return job.error_message;
    }

    return job.status_message ?? 'Awaiting agent execution details.';
  }

  protected isDeleting(policyId: number): boolean {
    return this.deletingId() === policyId;
  }

  protected isRunning(policyId: number): boolean {
    return this.runningPolicyId() === policyId;
  }

  protected activePolicyLimitMessage(): string {
    const metric = this.activePolicyMetric();
    const planName = this.plan()?.name ?? 'Free';

    if (!metric?.limit) {
      return `${planName} cannot activate additional backup policies right now.`;
    }

    return `${planName} allows up to ${metric.limit} active backup policies. Create the policy as inactive or pause an existing rule first.`;
  }

  protected retentionLimitMessage(): string {
    return `${this.plan()?.name ?? 'Free'} allows backup retention up to ${this.retentionLimit()} days.`;
  }

  protected managedStoragePolicyMessage(): string {
    const managed = this.managedStorage();

    if (managed === null || !managed.available) {
      return 'Platform-managed storage is not available on the current workspace plan.';
    }

    if (managed.requires_terms_acceptance) {
      return 'Accept the current managed storage legal documents before assigning backup policies to the platform-managed destination.';
    }

    if (this.managedStorageQuotaExhausted()) {
      return 'Platform-managed storage quota is exhausted. Purge expired artifacts or switch this policy to customer-managed storage before dispatching new backups.';
    }

    return 'Platform-managed storage is not ready for new policies right now.';
  }

  protected storageModeGuardrailMessage(): string {
    if (this.storageMode() === 'platform_managed') {
      return this.managedStoragePolicyMessage();
    }

    return 'Add at least one customer-managed storage target before assigning policies to customer-managed storage.';
  }

  protected policyRunBlocked(policy: BackupPolicy): boolean {
    if (policy.storage_mode !== 'platform_managed' && !policy.storage_target?.is_platform_managed) {
      return false;
    }

    const managed = this.managedStorage();

    return !managed?.ready || this.managedStorageQuotaExhausted();
  }

  protected policyRunBlockedMessage(policy: BackupPolicy): string {
    if (policy.storage_mode === 'platform_managed' || policy.storage_target?.is_platform_managed) {
      return this.managedStoragePolicyMessage();
    }

    return 'This policy can be dispatched.';
  }

  protected managedStorageWarningMessage(): string {
    const managed = this.managedStorage();

    if (!managed?.ready) {
      return this.managedStoragePolicyMessage();
    }

    if (this.managedStorageQuotaExhausted()) {
      return 'Managed storage is full. New platform-managed backup jobs stay blocked until capacity is reclaimed.';
    }

    const reservedBytes = this.managedStorageReservedBytes();

    if (reservedBytes > 0) {
      return `Managed storage is nearing capacity. ${this.formatBytes(reservedBytes)} is already reserved for queued or running backup jobs.`;
    }

    return 'Managed storage is nearing capacity. The next platform-managed backup may be rejected if it exceeds the remaining quota.';
  }

  protected managedStorageQuotaDetail(): string {
    const managed = this.managedStorage();

    if (!managed?.quota_bytes) {
      return 'Managed storage quota is not allocated on this workspace.';
    }

    const reservedBytes = this.managedStorageReservedBytes();
    const committedLabel = `${this.formatBytes(managed.usage_bytes)} committed`;

    if (reservedBytes <= 0) {
      return `${committedLabel} of ${this.formatBytes(managed.quota_bytes)} allocated.`;
    }

    return `${committedLabel}, ${this.formatBytes(reservedBytes)} reserved, ${this.formatBytes(managed.remaining_bytes ?? 0)} left.`;
  }

  private runPolicyErrorMessage(error: unknown): string {
    const meta = getApiErrorMeta(error);

    if (isWorkspaceLimitExceeded(error) && meta?.['metric'] === 'managed_storage_quota_gb') {
      return 'Platform-managed storage quota is exhausted or already fully reserved by in-flight jobs. Reclaim capacity or switch the policy to customer-managed storage.';
    }

    return getApiErrorMessage(error, 'The backup job could not be queued.');
  }

  private formatBytes(bytes: number): string {
    if (bytes <= 0) {
      return '0 B';
    }

    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    const exponent = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1);
    const value = bytes / 1024 ** exponent;

    return `${value.toFixed(value >= 10 || exponent === 0 ? 0 : 1)} ${units[exponent]}`;
  }

  private async loadPage(): Promise<void> {
    this.loading.set(true);
    this.pageError.set(null);

    try {
      const [
        policiesResponse,
        jobsResponse,
        agentsResponse,
        databaseConnectionsResponse,
        storageTargetsResponse,
      ] = await Promise.all([
        firstValueFrom(this.api.listBackupPolicies()),
        firstValueFrom(this.api.listBackupJobs({ limit: 12 })),
        firstValueFrom(this.api.listAgents()),
        firstValueFrom(this.api.listDatabaseConnections()),
        firstValueFrom(this.api.listStorageTargets()),
        this.subscriptionSummary.refresh(),
        this.workspaceStorageModes.refresh(),
      ]);

      this.policies.set(policiesResponse.data.backup_policies);
      this.jobs.set(jobsResponse.data.backup_jobs);
      this.agents.set(agentsResponse.data.agents);
      this.databaseConnections.set(databaseConnectionsResponse.data.database_connections);
      this.storageTargets.set(storageTargetsResponse.data.storage_targets);
      this.syncStorageTargetForMode();
    } catch (error) {
      this.pageError.set(
        getApiErrorMessage(
          error,
          'Backup orchestration data could not be loaded for this workspace.',
        ),
      );
    } finally {
      this.loading.set(false);
    }
  }

  private applyScheduleValidators(): void {
    this.form.controls.cron_expression.setValidators(
      this.requiresCron() ? [Validators.required] : [],
    );
    this.form.controls.cron_expression.updateValueAndValidity({
      emitEvent: false,
    });
  }

  private toPayload(): BackupPolicyPayload {
    const value = this.form.getRawValue();

    return {
      name: value.name.trim(),
      agent_id: Number(value.agent_id),
      database_connection_id: Number(value.database_connection_id),
      storage_target_id: Number(value.storage_target_id),
      storage_mode: value.storage_mode,
      backup_type: 'full',
      schedule_type: value.schedule_type,
      cron_expression: value.schedule_type === 'cron' ? this.nullable(value.cron_expression) : null,
      retention_days: Number(value.retention_days),
      compression_enabled: value.compression_enabled,
      encryption_enabled: value.encryption_enabled,
      is_active: value.is_active,
    };
  }

  private nullable(value: string): string | null {
    const trimmed = value.trim();

    return trimmed.length > 0 ? trimmed : null;
  }

  private preferredStorageMode(): StorageMode {
    const preferred = this.defaultStorageMode();

    if (preferred === 'platform_managed' && (this.platformManagedOption()?.eligible ?? false)) {
      return 'platform_managed';
    }

    if (this.customerManagedTargets().length > 0) {
      return 'customer_managed';
    }

    if (this.platformManagedTargets().length > 0) {
      return 'platform_managed';
    }

    return 'customer_managed';
  }

  private preferredStorageTargetId(storageMode: StorageMode): number {
    const targets =
      storageMode === 'platform_managed'
        ? this.platformManagedTargets()
        : this.customerManagedTargets();

    const preferred = targets.find((target) => target.is_default) ?? targets[0];

    return preferred?.id ?? 0;
  }

  private syncStorageTargetForMode(): void {
    const storageMode = this.form.controls.storage_mode.getRawValue();
    const currentTargetId = Number(this.form.controls.storage_target_id.getRawValue());
    const matchingTargetIds = new Set(
      (storageMode === 'platform_managed'
        ? this.platformManagedTargets()
        : this.customerManagedTargets()
      ).map((target) => target.id),
    );

    if (matchingTargetIds.has(currentTargetId)) {
      return;
    }

    this.form.controls.storage_target_id.setValue(this.preferredStorageTargetId(storageMode), {
      emitEvent: false,
    });
  }
}
