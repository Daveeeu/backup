import { Injectable, computed, inject, signal } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { getApiErrorMessage } from '../http/api-error.utils';
import {
  WorkspaceFeatureKey,
  WorkspaceSubscriptionSummary,
  WorkspaceUsageMetric,
  WorkspaceUsageMetricKey,
} from '../resources/workspace-resources.models';
import { WorkspaceResourcesApiService } from '../resources/workspace-resources.api';

type WorkspaceSubscriptionSummaryState = {
  loading: boolean;
  loaded: boolean;
  summary: WorkspaceSubscriptionSummary | null;
  error: string | null;
};

@Injectable({
  providedIn: 'root',
})
export class WorkspaceSubscriptionSummaryService {
  private readonly api = inject(WorkspaceResourcesApiService);

  private readonly state = signal<WorkspaceSubscriptionSummaryState>({
    loading: false,
    loaded: false,
    summary: null,
    error: null,
  });

  readonly loading = computed(() => this.state().loading);
  readonly loaded = computed(() => this.state().loaded);
  readonly summary = computed(() => this.state().summary);
  readonly error = computed(() => this.state().error);
  readonly usage = computed(() => this.state().summary?.usage ?? []);
  readonly plan = computed(() => this.state().summary?.plan ?? null);
  readonly subscription = computed(() => this.state().summary?.subscription ?? null);
  readonly limitState = computed(() => this.state().summary?.limit_state ?? null);
  readonly enabledFeatures = computed(() => this.state().summary?.enabled_features ?? []);
  readonly availableFeatures = computed(() => this.state().summary?.available_features ?? []);
  readonly managedStorage = computed(() => this.state().summary?.managed_storage ?? null);

  metric(key: WorkspaceUsageMetricKey): WorkspaceUsageMetric | null {
    return this.usage().find((metric) => metric.key === key) ?? null;
  }

  featureEnabled(key: WorkspaceFeatureKey): boolean {
    return this.enabledFeatures().includes(key);
  }

  async refresh(): Promise<WorkspaceSubscriptionSummary | null> {
    this.state.update((state) => ({
      ...state,
      loading: true,
      error: null,
    }));

    try {
      const response = await firstValueFrom(this.api.getSubscriptionSummary());

      this.state.set({
        loading: false,
        loaded: true,
        summary: response.data.summary,
        error: null,
      });

      return response.data.summary;
    } catch (error) {
      this.state.update((state) => ({
        ...state,
        loading: false,
        loaded: true,
        error: getApiErrorMessage(
          error,
          'Workspace subscription data could not be loaded right now.',
        ),
      }));

      return this.summary();
    }
  }
}
