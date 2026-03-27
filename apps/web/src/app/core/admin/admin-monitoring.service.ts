import { Injectable, WritableSignal, computed, inject, signal } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { getApiErrorMessage } from '../http/api-error.utils';
import { AdminMonitoringApiService } from './admin-monitoring.api';
import {
  ManagedStorageAcceptanceSummary,
  ManagedStorageAuditSummary,
  ManagedStorageExpiringArtifactsResponse,
  ManagedStorageMonitoringFilters,
  ManagedStorageOverview,
  ManagedStoragePurgeQueueResponse,
  ManagedStorageWorkspaceListResponse,
} from './admin-monitoring.models';

type AsyncState<T> = {
  loading: boolean;
  loaded: boolean;
  error: string | null;
  data: T | null;
};

const defaultFilters: ManagedStorageMonitoringFilters = {
  plan: null,
  acceptance_status: null,
  usage_state: null,
  retention_status: null,
  limit: 12,
  window_days: 14,
  days: 30,
};

@Injectable({
  providedIn: 'root',
})
export class AdminMonitoringService {
  private readonly api = inject(AdminMonitoringApiService);

  private readonly filterState = signal<ManagedStorageMonitoringFilters>(defaultFilters);
  private readonly overviewState = signal<AsyncState<ManagedStorageOverview>>({
    loading: false,
    loaded: false,
    error: null,
    data: null,
  });
  private readonly workspaceState = signal<AsyncState<ManagedStorageWorkspaceListResponse>>({
    loading: false,
    loaded: false,
    error: null,
    data: null,
  });
  private readonly acceptanceState = signal<AsyncState<ManagedStorageAcceptanceSummary>>({
    loading: false,
    loaded: false,
    error: null,
    data: null,
  });
  private readonly auditState = signal<AsyncState<ManagedStorageAuditSummary>>({
    loading: false,
    loaded: false,
    error: null,
    data: null,
  });
  private readonly expiringState = signal<AsyncState<ManagedStorageExpiringArtifactsResponse>>({
    loading: false,
    loaded: false,
    error: null,
    data: null,
  });
  private readonly purgeState = signal<AsyncState<ManagedStoragePurgeQueueResponse>>({
    loading: false,
    loaded: false,
    error: null,
    data: null,
  });

  readonly filters = this.filterState.asReadonly();
  readonly overview = computed(() => this.overviewState().data);
  readonly overviewLoading = computed(() => this.overviewState().loading);
  readonly overviewError = computed(() => this.overviewState().error);
  readonly workspaces = computed(() => this.workspaceState().data);
  readonly workspaceLoading = computed(() => this.workspaceState().loading);
  readonly workspaceError = computed(() => this.workspaceState().error);
  readonly acceptanceSummary = computed(() => this.acceptanceState().data);
  readonly acceptanceLoading = computed(() => this.acceptanceState().loading);
  readonly acceptanceError = computed(() => this.acceptanceState().error);
  readonly auditSummary = computed(() => this.auditState().data);
  readonly auditLoading = computed(() => this.auditState().loading);
  readonly auditError = computed(() => this.auditState().error);
  readonly expiringArtifacts = computed(() => this.expiringState().data);
  readonly expiringLoading = computed(() => this.expiringState().loading);
  readonly expiringError = computed(() => this.expiringState().error);
  readonly purgeQueue = computed(() => this.purgeState().data);
  readonly purgeLoading = computed(() => this.purgeState().loading);
  readonly purgeError = computed(() => this.purgeState().error);

  patchFilters(partial: Partial<ManagedStorageMonitoringFilters>): void {
    this.filterState.update((filters) => ({
      ...filters,
      ...partial,
    }));
  }

  resetFilters(): void {
    this.filterState.set(defaultFilters);
  }

  async refreshOverview(): Promise<ManagedStorageOverview | null> {
    return this.loadState(
      this.overviewState,
      async () => {
        const response = await firstValueFrom(this.api.getOverview(this.filters()));
        return response.data.overview;
      },
      'Managed storage overview could not be loaded.',
    );
  }

  async refreshWorkspaces(): Promise<ManagedStorageWorkspaceListResponse | null> {
    return this.loadState(
      this.workspaceState,
      async () => {
        const response = await firstValueFrom(this.api.listWorkspaces(this.filters()));
        return response.data;
      },
      'Managed storage workspace list could not be loaded.',
    );
  }

  async refreshCompliance(): Promise<void> {
    await Promise.all([
      this.loadState(
        this.acceptanceState,
        async () => {
          const response = await firstValueFrom(this.api.getAcceptanceSummary(this.filters()));
          return response.data.summary;
        },
        'Managed storage acceptance summary could not be loaded.',
      ),
      this.loadState(
        this.auditState,
        async () => {
          const response = await firstValueFrom(this.api.getAuditSummary(this.filters()));
          return response.data.summary;
        },
        'Managed storage audit summary could not be loaded.',
      ),
    ]);
  }

  async refreshRetention(): Promise<void> {
    await Promise.all([
      this.loadState(
        this.expiringState,
        async () => {
          const response = await firstValueFrom(this.api.getExpiringArtifacts(this.filters()));
          return response.data;
        },
        'Managed storage retention monitor could not be loaded.',
      ),
      this.loadState(
        this.purgeState,
        async () => {
          const response = await firstValueFrom(this.api.getPurgeQueue(this.filters()));
          return response.data;
        },
        'Managed storage purge queue could not be loaded.',
      ),
    ]);
  }

  private async loadState<T>(
    target: WritableSignal<AsyncState<T>>,
    loader: () => Promise<T>,
    fallbackMessage: string,
  ): Promise<T | null> {
    target.update((state) => ({
      ...state,
      loading: true,
      error: null,
    }));

    try {
      const data = await loader();

      target.set({
        loading: false,
        loaded: true,
        error: null,
        data,
      });

      return data;
    } catch (error) {
      target.update((state) => ({
        ...state,
        loading: false,
        loaded: true,
        error: getApiErrorMessage(error, fallbackMessage),
      }));

      return target().data;
    }
  }
}
