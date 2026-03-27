import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { getApiErrorMessage } from '../../../core/http/api-error.utils';
import { NotificationService } from '../../../core/notifications/notification.service';
import { WorkspaceResourcesApiService } from '../../../core/resources/workspace-resources.api';
import {
  LegalDocumentCode,
  LegalDocumentStatusItem,
  WorkspaceLegalAcceptanceStatus,
} from '../../../core/resources/workspace-resources.models';
import { WorkspaceSubscriptionSummaryService } from '../../../core/subscription/workspace-subscription-summary.service';
import { UiButtonComponent } from '../../../shared/ui/button/ui-button.component';
import { UiPanelComponent } from '../../../shared/ui/panel/ui-panel.component';
import { UiSkeletonComponent } from '../../../shared/ui/skeleton/ui-skeleton.component';

@Component({
  selector: 'app-compliance-page',
  standalone: true,
  imports: [RouterLink, UiButtonComponent, UiPanelComponent, UiSkeletonComponent],
  templateUrl: './compliance.page.html',
  styleUrl: './compliance.page.scss',
})
export class CompliancePageComponent implements OnInit {
  private readonly api = inject(WorkspaceResourcesApiService);
  private readonly notifications = inject(NotificationService);
  private readonly subscriptionSummary = inject(WorkspaceSubscriptionSummaryService);

  protected readonly loading = signal(true);
  protected readonly saving = signal(false);
  protected readonly pageError = signal<string | null>(null);
  protected readonly status = signal<WorkspaceLegalAcceptanceStatus | null>(null);
  protected readonly activeDocumentCode = signal<LegalDocumentCode | null>(null);
  protected readonly activeDocumentLoading = signal(false);
  protected readonly documentCache = signal<
    Partial<Record<LegalDocumentCode, LegalDocumentStatusItem>>
  >({});
  protected readonly checkedMissingVersionIds = signal<number[]>([]);

  protected readonly managedStorage = this.subscriptionSummary.managedStorage;
  protected readonly subscription = this.subscriptionSummary.subscription;
  protected readonly plan = this.subscriptionSummary.plan;
  protected readonly documents = computed(() => this.status()?.documents ?? []);
  protected readonly acceptedDocuments = computed(() =>
    this.documents().filter((document) => document.acceptance.accepted),
  );
  protected readonly missingDocuments = computed(() =>
    this.documents().filter(
      (document) => !document.acceptance.accepted && document.current_version !== null,
    ),
  );
  protected readonly requiredVersionIds = computed(() =>
    this.documents()
      .map((document) => document.current_version?.id ?? null)
      .filter((versionId): versionId is number => versionId !== null),
  );
  protected readonly missingVersionIds = computed(() =>
    this.missingDocuments()
      .map((document) => document.current_version?.id ?? null)
      .filter((versionId): versionId is number => versionId !== null),
  );
  protected readonly canSubmitConsent = computed(() => {
    const missing = this.missingVersionIds();

    return (
      missing.length > 0 &&
      missing.every((versionId) => this.checkedMissingVersionIds().includes(versionId))
    );
  });
  protected readonly activeDocument = computed(() => {
    const code = this.activeDocumentCode();

    if (!code) {
      return null;
    }

    return this.documentCache()[code] ?? null;
  });
  protected readonly readinessHeadline = computed(() => {
    const managed = this.managedStorage();

    if (!managed?.plan_feature_enabled) {
      return 'Platform-managed storage is locked to eligible plans.';
    }

    if (managed.degradation?.active) {
      return 'Platform-managed storage consent is recorded, but subscription state blocks new managed backups.';
    }

    if (!managed.configured) {
      return 'Platform-managed storage is unavailable in this environment.';
    }

    if (managed.ready) {
      return 'Platform-managed storage consent is complete for this workspace.';
    }

    return 'Current legal documents must be accepted before activation.';
  });
  protected readonly subscriptionStatusLabel = computed(
    () =>
      this.subscription()?.status_label ??
      (this.subscription()?.status ?? 'active').replaceAll('_', ' '),
  );

  async ngOnInit(): Promise<void> {
    await Promise.all([this.loadStatus(), this.subscriptionSummary.refresh()]);
  }

  protected async reload(): Promise<void> {
    await Promise.all([this.loadStatus(), this.subscriptionSummary.refresh()]);
  }

  protected isDocumentExpanded(documentCode: LegalDocumentCode): boolean {
    return this.activeDocumentCode() === documentCode;
  }

  protected async toggleDocument(document: LegalDocumentStatusItem): Promise<void> {
    if (this.activeDocumentCode() === document.code) {
      this.activeDocumentCode.set(null);
      return;
    }

    this.activeDocumentCode.set(document.code);

    if (this.documentCache()[document.code]) {
      return;
    }

    this.activeDocumentLoading.set(true);

    try {
      const response = await firstValueFrom(this.api.getLegalDocument(document.code));

      this.documentCache.update((cache) => ({
        ...cache,
        [document.code]: response.data.document,
      }));
    } catch (error) {
      this.notifications.danger(
        'Document unavailable',
        getApiErrorMessage(error, 'The selected legal document could not be loaded right now.'),
      );
    } finally {
      this.activeDocumentLoading.set(false);
    }
  }

  protected toggleAcceptance(versionId: number, checked: boolean): void {
    this.checkedMissingVersionIds.update((selected) => {
      if (checked) {
        return [...selected, versionId].filter(
          (current, index, values) => values.indexOf(current) === index,
        );
      }

      return selected.filter((current) => current !== versionId);
    });
  }

  protected isChecked(versionId: number): boolean {
    return this.checkedMissingVersionIds().includes(versionId);
  }

  protected async confirmManagedStorageConsent(): Promise<void> {
    if (!this.canSubmitConsent()) {
      this.notifications.danger(
        'Confirmation incomplete',
        'Review and confirm every current legal document before enabling platform-managed storage.',
      );
      return;
    }

    this.saving.set(true);

    try {
      await firstValueFrom(
        this.api.acceptLegalDocuments('managed_storage_enabled', this.requiredVersionIds()),
      );

      this.notifications.success(
        'Platform-managed storage enabled',
        'The workspace legal package is recorded and the platform-managed destination is now available.',
      );

      this.checkedMissingVersionIds.set([]);
      await Promise.all([this.loadStatus(), this.subscriptionSummary.refresh()]);
    } catch (error) {
      this.notifications.danger(
        'Consent could not be saved',
        getApiErrorMessage(error, 'The legal acceptance could not be recorded right now.'),
      );
      await Promise.all([this.loadStatus(), this.subscriptionSummary.refresh()]);
    } finally {
      this.saving.set(false);
    }
  }

  protected formatDate(value: string | null): string {
    if (!value) {
      return 'Not recorded';
    }

    return new Intl.DateTimeFormat('en-US', {
      dateStyle: 'medium',
      timeStyle: 'short',
    }).format(new Date(value));
  }

  protected formatBytes(value: number | null | undefined): string {
    if (!value || value <= 0) {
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

  protected documentStatusLabel(document: LegalDocumentStatusItem): string {
    return document.acceptance.accepted ? 'Accepted' : 'Pending';
  }

  protected acceptanceDetail(document: LegalDocumentStatusItem): string {
    if (!document.acceptance.accepted) {
      return 'Awaiting workspace acceptance for the current published version.';
    }

    return `Accepted ${this.formatDate(document.acceptance.accepted_at)} by ${
      document.acceptance.accepted_by?.name ?? 'an operator'
    }.`;
  }

  private async loadStatus(): Promise<void> {
    this.loading.set(true);
    this.pageError.set(null);

    try {
      const response = await firstValueFrom(
        this.api.getLegalAcceptanceStatus('managed_storage_enabled'),
      );
      this.status.set(response.data.status);
      this.checkedMissingVersionIds.set([]);
    } catch (error) {
      this.pageError.set(
        getApiErrorMessage(error, 'Compliance data could not be loaded for the current workspace.'),
      );
    } finally {
      this.loading.set(false);
    }
  }
}
