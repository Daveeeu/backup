import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { firstValueFrom } from 'rxjs';
import {
  getApiErrorMessage,
  getValidationErrors,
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
import { UiSpinnerComponent } from '../../../shared/ui/spinner/ui-spinner.component';

@Component({
  selector: 'app-storage-targets-page',
  standalone: true,
  imports: [
    ReactiveFormsModule,
    UiButtonComponent,
    UiPanelComponent,
    UiSpinnerComponent,
  ],
  templateUrl: './storage-targets.page.html',
  styleUrl: './storage-targets.page.scss',
})
export class StorageTargetsPageComponent implements OnInit {
  private readonly formBuilder = inject(FormBuilder);
  private readonly api = inject(WorkspaceResourcesApiService);
  private readonly notifications = inject(NotificationService);
  private readonly subscriptionSummary = inject(
    WorkspaceSubscriptionSummaryService,
  );

  protected readonly loading = signal(true);
  protected readonly saving = signal(false);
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
    () =>
      this.items().find((item) => item.id === this.editingId()) ?? null,
  );
  protected readonly storageMetric = computed(() =>
    this.subscriptionSummary.metric('storage_targets'),
  );
  protected readonly plan = this.subscriptionSummary.plan;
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
    await Promise.all([
      this.loadStorageTargets(),
      this.subscriptionSummary.refresh(),
    ]);
    this.openCreate();
  }

  protected async reload(): Promise<void> {
    await Promise.all([
      this.loadStorageTargets(),
      this.subscriptionSummary.refresh(),
    ]);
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
      is_default: this.items().length === 0,
    });
    this.form.markAsPristine();
    this.validationErrors.set({});
    this.formError.set(null);
    this.applySecretValidators(false);
  }

  protected openEdit(storageTarget: StorageTarget): void {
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
        await firstValueFrom(
          this.api.updateStorageTarget(this.editingId() as number, payload),
        );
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

      await Promise.all([
        this.loadStorageTargets(),
        this.subscriptionSummary.refresh(),
      ]);
      this.openCreate();
      this.panelOpen.set(false);
    } catch (error) {
      if (isWorkspaceLimitExceeded(error)) {
        await this.subscriptionSummary.refresh();
      }

      this.formError.set(
        getApiErrorMessage(
          error,
          'The storage target could not be saved right now.',
        ),
      );
      this.validationErrors.set(getValidationErrors(error));
    } finally {
      this.saving.set(false);
    }
  }

  protected async testTarget(storageTarget: StorageTarget): Promise<void> {
    this.testingId.set(storageTarget.id);

    try {
      const response = await firstValueFrom(
        this.api.testStorageTarget(storageTarget.id),
      );

      this.notifications.success(
        'Storage test succeeded',
        response.data.result.message,
      );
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
    if (
      !globalThis.confirm(
        `Delete "${storageTarget.name}" from this workspace?`,
      )
    ) {
      return;
    }

    this.deletingId.set(storageTarget.id);

    try {
      await firstValueFrom(this.api.deleteStorageTarget(storageTarget.id));
      this.notifications.success(
        'Storage target deleted',
        'The workspace destination was removed.',
      );
      await Promise.all([
        this.loadStorageTargets(),
        this.subscriptionSummary.refresh(),
      ]);

      if (this.editingId() === storageTarget.id) {
        this.openCreate();
      }
    } catch (error) {
      this.notifications.danger(
        'Delete failed',
        getApiErrorMessage(
          error,
          'The storage target could not be deleted right now.',
        ),
      );
    } finally {
      this.deletingId.set(null);
    }
  }

  protected fieldError(
    field:
      | 'name'
      | 'bucket'
      | 'region'
      | 'access_key'
      | 'secret_key',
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
      return `${planName} workspace capacity for storage targets is currently unavailable.`;
    }

    return `${planName} allows up to ${metric.limit} storage targets per workspace. Delete an unused target or wait for upgrades to unlock more capacity.`;
  }

  private async loadStorageTargets(): Promise<void> {
    this.loading.set(true);
    this.pageError.set(null);

    try {
      const response = await firstValueFrom(this.api.listStorageTargets());
      this.items.set(response.data.storage_targets);
    } catch (error) {
      this.pageError.set(
        getApiErrorMessage(
          error,
          'Storage targets could not be loaded for the current workspace.',
        ),
      );
    } finally {
      this.loading.set(false);
    }
  }

  private applySecretValidators(isEditing: boolean): void {
    this.form.controls.access_key.setValidators(
      isEditing ? [] : [Validators.required],
    );
    this.form.controls.secret_key.setValidators(
      isEditing ? [] : [Validators.required],
    );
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
      ...(this.shouldSendSecret(value.access_key)
        ? { access_key: value.access_key.trim() }
        : {}),
      ...(this.shouldSendSecret(value.secret_key)
        ? { secret_key: value.secret_key.trim() }
        : {}),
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
