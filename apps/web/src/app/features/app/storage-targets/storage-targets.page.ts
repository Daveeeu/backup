import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { firstValueFrom } from 'rxjs';
import {
  getApiErrorMessage,
  getValidationErrors,
  isWorkspaceFeatureConsentRequired,
  isWorkspaceFeatureUnavailable,
  isWorkspaceLimitExceeded,
} from '../../../core/http/api-error.utils';
import { NotificationService } from '../../../core/notifications/notification.service';
import { WorkspaceResourcesApiService } from '../../../core/resources/workspace-resources.api';
import {
  StorageTarget,
  StorageTargetPayload,
  StorageTargetProvider,
} from '../../../core/resources/workspace-resources.models';
import { WorkspaceSubscriptionSummaryService } from '../../../core/subscription/workspace-subscription-summary.service';
import { UiButtonComponent } from '../../../shared/ui/button/ui-button.component';
import { UiPanelComponent } from '../../../shared/ui/panel/ui-panel.component';
import { UiSkeletonComponent } from '../../../shared/ui/skeleton/ui-skeleton.component';

@Component({
  selector: 'app-storage-targets-page',
  standalone: true,
  imports: [ReactiveFormsModule, UiButtonComponent, UiPanelComponent, UiSkeletonComponent],
  templateUrl: './storage-targets.page.html',
  styleUrl: './storage-targets.page.scss',
})
export class StorageTargetsPageComponent implements OnInit {
  private readonly formBuilder = inject(FormBuilder);
  private readonly api = inject(WorkspaceResourcesApiService);
  private readonly notifications = inject(NotificationService);
  private readonly subscriptionSummary = inject(WorkspaceSubscriptionSummaryService);

  protected readonly loading = signal(true);
  protected readonly saving = signal(false);
  protected readonly acceptingManagedStorage = signal(false);
  protected readonly testingId = signal<number | null>(null);
  protected readonly deletingId = signal<number | null>(null);
  protected readonly pageError = signal<string | null>(null);
  protected readonly formError = signal<string | null>(null);
  protected readonly validationErrors = signal<Record<string, string[]>>({});
  protected readonly items = signal<StorageTarget[]>([]);
  protected readonly editingId = signal<number | null>(null);
  protected readonly panelOpen = signal(true);
  protected readonly providerOptions: Array<{
    value: StorageTargetProvider;
    label: string;
  }> = [
    {
      value: 's3',
      label: 'Amazon S3',
    },
    {
      value: 'minio',
      label: 'MinIO',
    },
  ];

  protected readonly isEditing = computed(() => this.editingId() !== null);
  protected readonly selectedTarget = computed(
    () => this.items().find((item) => item.id === this.editingId()) ?? null,
  );
  protected readonly storageMetric = computed(() =>
    this.subscriptionSummary.metric('storage_targets'),
  );
  protected readonly plan = this.subscriptionSummary.plan;
  protected readonly managedStorage = this.subscriptionSummary.managedStorage;
  protected readonly userTargets = computed(() =>
    this.items().filter((item) => !item.is_platform_managed),
  );
  protected readonly canCreateNewTarget = computed(
    () => this.isEditing() || !(this.storageMetric()?.reached ?? false),
  );

  protected readonly form = this.formBuilder.nonNullable.group({
    name: ['', [Validators.required, Validators.minLength(2)]],
    provider: ['s3' as StorageTargetProvider, [Validators.required]],
    bucket: ['', [Validators.required]],
    region: ['us-east-1', [Validators.required]],
    endpoint: [''],
    access_key: [''],
    secret_key: [''],
    prefix: [''],
    is_default: [false],
  });

  async ngOnInit(): Promise<void> {
    this.applySecretValidators(false);
    await Promise.all([this.loadStorageTargets(), this.subscriptionSummary.refresh()]);
    this.openCreate();
  }

  protected async reload(): Promise<void> {
    await Promise.all([this.loadStorageTargets(), this.subscriptionSummary.refresh()]);
  }

  protected openCreate(): void {
    this.editingId.set(null);
    this.panelOpen.set(true);
    this.form.reset({
      name: '',
      provider: 's3',
      bucket: '',
      region: 'us-east-1',
      endpoint: '',
      access_key: '',
      secret_key: '',
      prefix: '',
      is_default: this.userTargets().length === 0,
    });
    this.form.markAsPristine();
    this.validationErrors.set({});
    this.formError.set(null);
    this.applySecretValidators(false);
  }

  protected openEdit(storageTarget: StorageTarget): void {
    if (!storageTarget.is_mutable) {
      return;
    }

    this.editingId.set(storageTarget.id);
    this.panelOpen.set(true);
    this.form.reset({
      name: storageTarget.name,
      provider: storageTarget.provider,
      bucket: storageTarget.bucket,
      region: storageTarget.region,
      endpoint: storageTarget.endpoint ?? '',
      access_key: '',
      secret_key: '',
      prefix: storageTarget.prefix ?? '',
      is_default: storageTarget.is_default,
    });
    this.form.markAsPristine();
    this.validationErrors.set({});
    this.formError.set(null);
    this.applySecretValidators(true);
  }

  protected closePanel(): void {
    this.panelOpen.set(false);
    this.formError.set(null);
    this.validationErrors.set({});
  }

  protected async submit(): Promise<void> {
    if (!this.isEditing() && !this.canCreateNewTarget()) {
      this.formError.set(this.storageLimitMessage());
      return;
    }

    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }

    this.saving.set(true);
    this.formError.set(null);
    this.validationErrors.set({});

    try {
      const payload = this.toPayload();

      if (this.isEditing()) {
        await firstValueFrom(this.api.updateStorageTarget(this.editingId() as number, payload));
        this.notifications.success(
          'Storage target updated',
          'The workspace artifact destination is ready for future backup jobs.',
        );
      } else {
        await firstValueFrom(this.api.createStorageTarget(payload));
        this.notifications.success(
          'Storage target created',
          'The workspace now has a user-owned artifact destination.',
        );
      }

      await Promise.all([this.loadStorageTargets(), this.subscriptionSummary.refresh()]);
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
        getApiErrorMessage(error, 'The storage target could not be saved right now.'),
      );
      this.validationErrors.set(getValidationErrors(error));
    } finally {
      this.saving.set(false);
    }
  }

  protected async testTarget(storageTarget: StorageTarget): Promise<void> {
    if (!storageTarget.is_mutable) {
      return;
    }

    this.testingId.set(storageTarget.id);

    try {
      const response = await firstValueFrom(this.api.testStorageTarget(storageTarget.id));

      this.notifications.success('Storage test succeeded', response.data.result.message);
    } catch (error) {
      this.notifications.danger(
        'Storage test failed',
        getApiErrorMessage(error, 'The storage target could not be reached.'),
      );
    } finally {
      this.testingId.set(null);
    }
  }

  protected async deleteTarget(storageTarget: StorageTarget): Promise<void> {
    if (!storageTarget.is_mutable) {
      return;
    }

    if (!globalThis.confirm(`Delete "${storageTarget.name}" from this workspace?`)) {
      return;
    }

    this.deletingId.set(storageTarget.id);

    try {
      await firstValueFrom(this.api.deleteStorageTarget(storageTarget.id));
      this.notifications.success(
        'Storage target deleted',
        'The workspace destination was removed.',
      );
      await Promise.all([this.loadStorageTargets(), this.subscriptionSummary.refresh()]);

      if (this.editingId() === storageTarget.id) {
        this.openCreate();
      }
    } catch (error) {
      this.notifications.danger(
        'Delete failed',
        getApiErrorMessage(error, 'The storage target could not be deleted right now.'),
      );
    } finally {
      this.deletingId.set(null);
    }
  }

  protected fieldError(
    field: 'name' | 'bucket' | 'region' | 'access_key' | 'secret_key',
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

    return this.validationErrors()[field]?.[0] ?? null;
  }

  protected providerLabel(provider: StorageTargetProvider): string {
    return provider === 'minio' ? 'MinIO' : 'Amazon S3';
  }

  protected sourceLabel(storageTarget: StorageTarget): string {
    return storageTarget.is_platform_managed ? 'Platform-managed' : 'User-provided';
  }

  protected async acceptManagedStorageTerms(): Promise<void> {
    const termsVersion = this.managedStorage()?.terms.version;

    if (!termsVersion) {
      return;
    }

    this.acceptingManagedStorage.set(true);

    try {
      await firstValueFrom(this.api.acceptManagedStorageTerms(termsVersion));
      this.notifications.success(
        'Managed storage enabled',
        'The workspace can now target platform-managed backup storage.',
      );
      await Promise.all([this.loadStorageTargets(), this.subscriptionSummary.refresh()]);
    } catch (error) {
      if (isWorkspaceFeatureUnavailable(error) || isWorkspaceFeatureConsentRequired(error)) {
        await this.subscriptionSummary.refresh();
      }

      this.notifications.danger(
        'Managed storage unavailable',
        getApiErrorMessage(error, 'The managed storage terms could not be accepted right now.'),
      );
    } finally {
      this.acceptingManagedStorage.set(false);
    }
  }

  protected isTesting(storageTargetId: number): boolean {
    return this.testingId() === storageTargetId;
  }

  protected isDeleting(storageTargetId: number): boolean {
    return this.deletingId() === storageTargetId;
  }

  protected storageLimitMessage(): string {
    const metric = this.storageMetric();
    const planName = this.plan()?.name ?? 'Free';

    if (!metric?.limit) {
      return `${planName} workspace capacity for user-provided storage targets is currently unavailable.`;
    }

    return `${planName} allows up to ${metric.limit} user-provided storage targets per workspace. Delete an unused destination or wait for upgrades to unlock more capacity.`;
  }

  protected managedStorageHeadline(): string {
    const managed = this.managedStorage();

    if (!managed?.available) {
      return 'Platform-managed storage is locked on this plan.';
    }

    if (managed.ready) {
      return 'Platform-managed storage is active for this workspace.';
    }

    return 'Platform-managed storage is available after terms acceptance.';
  }

  protected managedStorageDescription(): string {
    const managed = this.managedStorage();

    if (!managed?.available) {
      return 'Upgrade placeholders stay non-billable for now, but the backend already gates platform-managed storage behind eligible subscription plans.';
    }

    if (managed.ready) {
      return 'Backups can land directly in the platform-managed object tier with quota and retention enforcement, while the Laravel API still stores metadata only.';
    }

    return 'Before the workspace can store data on platform-managed infrastructure, an admin must accept the current managed storage terms and retention constraints.';
  }

  protected managedStorageQuotaLabel(): string {
    const managed = this.managedStorage();

    if (!managed?.quota_bytes) {
      return 'Quota unavailable';
    }

    return `${this.formatBytes(managed.usage_bytes)} / ${this.formatBytes(managed.quota_bytes)}`;
  }

  protected formatBytes(value: number): string {
    if (value >= 1024 * 1024 * 1024) {
      return `${(value / (1024 * 1024 * 1024)).toFixed(1)} GB`;
    }

    if (value >= 1024 * 1024) {
      return `${(value / (1024 * 1024)).toFixed(1)} MB`;
    }

    if (value >= 1024) {
      return `${(value / 1024).toFixed(1)} KB`;
    }

    return `${value} B`;
  }

  private async loadStorageTargets(): Promise<void> {
    this.loading.set(true);
    this.pageError.set(null);

    try {
      const response = await firstValueFrom(this.api.listStorageTargets());
      this.items.set(
        [...response.data.storage_targets].sort((left, right) => {
          if (left.is_platform_managed === right.is_platform_managed) {
            return right.id - left.id;
          }

          return left.is_platform_managed ? -1 : 1;
        }),
      );
    } catch (error) {
      this.pageError.set(
        getApiErrorMessage(error, 'Storage targets could not be loaded for the current workspace.'),
      );
    } finally {
      this.loading.set(false);
    }
  }

  private applySecretValidators(isEditing: boolean): void {
    this.form.controls.access_key.setValidators(isEditing ? [] : [Validators.required]);
    this.form.controls.secret_key.setValidators(isEditing ? [] : [Validators.required]);
    this.form.controls.access_key.updateValueAndValidity({
      emitEvent: false,
    });
    this.form.controls.secret_key.updateValueAndValidity({
      emitEvent: false,
    });
  }

  private toPayload(): StorageTargetPayload {
    const value = this.form.getRawValue();

    return {
      name: value.name.trim(),
      provider: value.provider,
      bucket: value.bucket.trim(),
      region: value.region.trim(),
      endpoint: this.nullable(value.endpoint),
      prefix: this.nullable(value.prefix),
      ...(this.shouldSendSecret(value.access_key) ? { access_key: value.access_key.trim() } : {}),
      ...(this.shouldSendSecret(value.secret_key) ? { secret_key: value.secret_key.trim() } : {}),
      is_default: value.is_default,
    };
  }

  private shouldSendSecret(value: string): boolean {
    return value.trim().length > 0 || !this.isEditing();
  }

  private nullable(value: string): string | null {
    const trimmed = value.trim();

    return trimmed.length > 0 ? trimmed : null;
  }
}
