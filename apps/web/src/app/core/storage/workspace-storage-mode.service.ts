import { Injectable, computed, inject, signal } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { AuthSessionService } from '../auth/auth-session.service';
import { getApiErrorMessage } from '../http/api-error.utils';
import {
  ManagedStorageOnboardingState,
  StorageMode,
  StorageModeAvailability,
  StorageModeAvailabilityItem,
} from '../resources/workspace-resources.models';
import { WorkspaceResourcesApiService } from '../resources/workspace-resources.api';

type WorkspaceStorageModeState = {
  loading: boolean;
  loaded: boolean;
  saving: boolean;
  availability: StorageModeAvailability | null;
  onboarding: ManagedStorageOnboardingState | null;
  error: string | null;
};

@Injectable({
  providedIn: 'root',
})
export class WorkspaceStorageModeService {
  private readonly api = inject(WorkspaceResourcesApiService);
  private readonly auth = inject(AuthSessionService);

  private readonly state = signal<WorkspaceStorageModeState>({
    loading: false,
    loaded: false,
    saving: false,
    availability: null,
    onboarding: null,
    error: null,
  });

  readonly loading = computed(() => this.state().loading);
  readonly loaded = computed(() => this.state().loaded);
  readonly saving = computed(() => this.state().saving);
  readonly error = computed(() => this.state().error);
  readonly availability = computed(() => this.state().availability);
  readonly onboarding = computed(() => this.state().onboarding);
  readonly defaultStorageMode = computed<StorageMode>(
    () => this.state().availability?.default_storage_mode ?? 'customer_managed',
  );
  readonly customerManaged = computed<StorageModeAvailabilityItem | null>(
    () => this.state().availability?.modes.customer_managed ?? null,
  );
  readonly platformManaged = computed<StorageModeAvailabilityItem | null>(
    () => this.state().availability?.modes.platform_managed ?? null,
  );

  async refresh(): Promise<void> {
    this.state.update((state) => ({
      ...state,
      loading: true,
      error: null,
    }));

    try {
      const [availabilityResponse, onboardingResponse] = await Promise.all([
        firstValueFrom(this.api.getStorageModeAvailability()),
        firstValueFrom(this.api.getManagedStorageOnboardingState()),
      ]);

      this.state.set({
        loading: false,
        loaded: true,
        saving: false,
        availability: availabilityResponse.data.availability,
        onboarding: onboardingResponse.data.onboarding,
        error: null,
      });
    } catch (error) {
      this.state.update((state) => ({
        ...state,
        loading: false,
        loaded: true,
        error: getApiErrorMessage(
          error,
          'Workspace storage mode state could not be loaded right now.',
        ),
      }));
    }
  }

  async setDefaultStorageMode(storageMode: StorageMode): Promise<void> {
    this.state.update((state) => ({
      ...state,
      saving: true,
      error: null,
    }));

    try {
      const response = await firstValueFrom(this.api.updateStorageModePreference(storageMode));

      this.state.update((state) => ({
        ...state,
        saving: false,
        loaded: true,
        availability: response.data.availability,
        onboarding: response.data.onboarding,
        error: null,
      }));

      await this.auth.refreshAccount();
    } catch (error) {
      this.state.update((state) => ({
        ...state,
        saving: false,
        error: getApiErrorMessage(
          error,
          'The default storage mode could not be updated right now.',
        ),
      }));

      throw error;
    }
  }
}
