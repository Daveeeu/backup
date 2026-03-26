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
  DatabaseConnectionDriver,
  DatabaseConnectionItem,
  DatabaseConnectionPayload,
} from '../../../core/resources/workspace-resources.models';
import { WorkspaceSubscriptionSummaryService } from '../../../core/subscription/workspace-subscription-summary.service';
import { UiButtonComponent } from '../../../shared/ui/button/ui-button.component';
import { UiPanelComponent } from '../../../shared/ui/panel/ui-panel.component';
import { UiSpinnerComponent } from '../../../shared/ui/spinner/ui-spinner.component';

@Component({
  selector: 'app-database-connections-page',
  standalone: true,
  imports: [
    ReactiveFormsModule,
    UiButtonComponent,
    UiPanelComponent,
    UiSpinnerComponent,
  ],
  templateUrl: './database-connections.page.html',
  styleUrl: './database-connections.page.scss',
})
export class DatabaseConnectionsPageComponent implements OnInit {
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
  protected readonly items = signal<DatabaseConnectionItem[]>([]);
  protected readonly editingId = signal<number | null>(null);
  protected readonly panelOpen = signal(true);
  protected readonly driverOptions: Array<{
    value: DatabaseConnectionDriver;
    label: string;
  }> = [
    {
      value: 'postgres',
      label: 'PostgreSQL',
    },
    {
      value: 'mysql',
      label: 'MySQL',
    },
  ];

  protected readonly isEditing = computed(() => this.editingId() !== null);
  protected readonly selectedConnection = computed(
    () =>
      this.items().find((item) => item.id === this.editingId()) ?? null,
  );
  protected readonly databaseMetric = computed(() =>
    this.subscriptionSummary.metric('database_connections'),
  );
  protected readonly plan = this.subscriptionSummary.plan;
  protected readonly canCreateNewConnection = computed(
    () => this.isEditing() || !(this.databaseMetric()?.reached ?? false),
  );

  protected readonly form = this.formBuilder.nonNullable.group({
    name: ['', [Validators.required, Validators.minLength(2)]],
    driver: ['postgres' as DatabaseConnectionDriver, [Validators.required]],
    host: ['', [Validators.required]],
    port: [5432, [Validators.required, Validators.min(1), Validators.max(65535)]],
    database: ['', [Validators.required]],
    username: ['', [Validators.required]],
    password: [''],
    ssl_mode: ['prefer'],
  });

  async ngOnInit(): Promise<void> {
    this.applyPasswordValidators(false);
    await Promise.all([
      this.loadDatabaseConnections(),
      this.subscriptionSummary.refresh(),
    ]);
    this.openCreate();
  }

  protected async reload(): Promise<void> {
    await Promise.all([
      this.loadDatabaseConnections(),
      this.subscriptionSummary.refresh(),
    ]);
  }

  protected openCreate(): void {
    this.editingId.set(null);
    this.panelOpen.set(true);
    this.form.reset({
      name: '',
      driver: 'postgres',
      host: '',
      port: 5432,
      database: '',
      username: '',
      password: '',
      ssl_mode: 'prefer',
    });
    this.form.markAsPristine();
    this.validationErrors.set({});
    this.formError.set(null);
    this.applyPasswordValidators(false);
  }

  protected openEdit(connection: DatabaseConnectionItem): void {
    this.editingId.set(connection.id);
    this.panelOpen.set(true);
    this.form.reset({
      name: connection.name,
      driver: connection.driver,
      host: connection.host,
      port: connection.port,
      database: connection.database,
      username: connection.username,
      password: '',
      ssl_mode: connection.ssl_mode ?? '',
    });
    this.form.markAsPristine();
    this.validationErrors.set({});
    this.formError.set(null);
    this.applyPasswordValidators(true);
  }

  protected closePanel(): void {
    this.panelOpen.set(false);
    this.formError.set(null);
    this.validationErrors.set({});
  }

  protected async submit(): Promise<void> {
    if (!this.isEditing() && !this.canCreateNewConnection()) {
      this.formError.set(this.databaseLimitMessage());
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
          this.api.updateDatabaseConnection(this.editingId() as number, payload),
        );
        this.notifications.success(
          'Database connection updated',
          'The source definition is ready for future backup workflows.',
        );
      } else {
        await firstValueFrom(this.api.createDatabaseConnection(payload));
        this.notifications.success(
          'Database connection created',
          'The source is now available inside this workspace.',
        );
      }

      await Promise.all([
        this.loadDatabaseConnections(),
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
          'The database connection could not be saved right now.',
        ),
      );
      this.validationErrors.set(getValidationErrors(error));
    } finally {
      this.saving.set(false);
    }
  }

  protected async testConnection(connection: DatabaseConnectionItem): Promise<void> {
    this.testingId.set(connection.id);

    try {
      const response = await firstValueFrom(
        this.api.testDatabaseConnection(connection.id),
      );

      this.notifications.success(
        'Database test succeeded',
        response.data.result.message,
      );
    } catch (error) {
      this.notifications.danger(
        'Database test failed',
        getApiErrorMessage(
          error,
          'The database connection could not be verified.',
        ),
      );
    } finally {
      this.testingId.set(null);
    }
  }

  protected async deleteConnection(connection: DatabaseConnectionItem): Promise<void> {
    if (
      !globalThis.confirm(
        `Delete "${connection.name}" from this workspace?`,
      )
    ) {
      return;
    }

    this.deletingId.set(connection.id);

    try {
      await firstValueFrom(this.api.deleteDatabaseConnection(connection.id));
      this.notifications.success(
        'Database connection deleted',
        'The workspace source definition was removed.',
      );
      await Promise.all([
        this.loadDatabaseConnections(),
        this.subscriptionSummary.refresh(),
      ]);

      if (this.editingId() === connection.id) {
        this.openCreate();
      }
    } catch (error) {
      this.notifications.danger(
        'Delete failed',
        getApiErrorMessage(
          error,
          'The database connection could not be deleted right now.',
        ),
      );
    } finally {
      this.deletingId.set(null);
    }
  }

  protected fieldError(
    field:
      | 'name'
      | 'host'
      | 'database'
      | 'username'
      | 'password'
      | 'port',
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
      return 'Use a valid network port.';
    }

    return this.validationErrors()[field]?.[0] ?? null;
  }

  protected driverLabel(driver: DatabaseConnectionDriver): string {
    return driver === 'mysql' ? 'MySQL' : 'PostgreSQL';
  }

  protected isTesting(connectionId: number): boolean {
    return this.testingId() === connectionId;
  }

  protected isDeleting(connectionId: number): boolean {
    return this.deletingId() === connectionId;
  }

  protected databaseLimitMessage(): string {
    const metric = this.databaseMetric();
    const planName = this.plan()?.name ?? 'Free';

    if (!metric?.limit) {
      return `${planName} workspace capacity for database connections is currently unavailable.`;
    }

    return `${planName} allows up to ${metric.limit} database connections per workspace. Delete an unused source or wait for paid plan upgrades before adding more.`;
  }

  private async loadDatabaseConnections(): Promise<void> {
    this.loading.set(true);
    this.pageError.set(null);

    try {
      const response = await firstValueFrom(this.api.listDatabaseConnections());
      this.items.set(response.data.database_connections);
    } catch (error) {
      this.pageError.set(
        getApiErrorMessage(
          error,
          'Database connections could not be loaded for this workspace.',
        ),
      );
    } finally {
      this.loading.set(false);
    }
  }

  private applyPasswordValidators(isEditing: boolean): void {
    this.form.controls.password.setValidators(
      isEditing ? [] : [Validators.required],
    );
    this.form.controls.password.updateValueAndValidity({
      emitEvent: false,
    });
  }

  private toPayload(): DatabaseConnectionPayload {
    const value = this.form.getRawValue();

    return {
      name: value.name.trim(),
      driver: value.driver,
      host: value.host.trim(),
      port: Number(value.port),
      database: value.database.trim(),
      username: value.username.trim(),
      ...(value.password.trim().length > 0 || !this.isEditing()
        ? { password: value.password.trim() }
        : {}),
      ssl_mode: this.nullable(value.ssl_mode),
    };
  }

  private nullable(value: string): string | null {
    const trimmed = value.trim();

    return trimmed.length > 0 ? trimmed : null;
  }
}
