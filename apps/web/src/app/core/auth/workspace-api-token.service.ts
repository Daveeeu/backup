import { Injectable, computed, inject, signal } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { getApiErrorMessage } from '../http/api-error.utils';
import { AuthApiService } from './auth.api';
import {
  CreateWorkspaceApiTokenPayload,
  MachineTokenScopeDefinition,
  WorkspaceApiToken,
} from './auth.models';

type CreatedWorkspaceApiToken = {
  token: WorkspaceApiToken;
  plainTextToken: string;
};

type WorkspaceApiTokenState = {
  loading: boolean;
  saving: boolean;
  error: string | null;
  revokingIds: string[];
  tokens: WorkspaceApiToken[];
  availableScopes: MachineTokenScopeDefinition[];
  createdToken: CreatedWorkspaceApiToken | null;
};

@Injectable({
  providedIn: 'root',
})
export class WorkspaceApiTokenService {
  private readonly api = inject(AuthApiService);

  private readonly state = signal<WorkspaceApiTokenState>({
    loading: false,
    saving: false,
    error: null,
    revokingIds: [],
    tokens: [],
    availableScopes: [],
    createdToken: null,
  });

  readonly loading = computed(() => this.state().loading);
  readonly saving = computed(() => this.state().saving);
  readonly error = computed(() => this.state().error);
  readonly tokens = computed(() => this.state().tokens);
  readonly availableScopes = computed(() => this.state().availableScopes);
  readonly createdToken = computed(() => this.state().createdToken);

  isRevoking(tokenId: string): boolean {
    return this.state().revokingIds.includes(tokenId);
  }

  async refresh(): Promise<void> {
    this.state.update((state) => ({
      ...state,
      loading: true,
      error: null,
    }));

    try {
      const response = await firstValueFrom(this.api.listWorkspaceApiTokens());

      this.state.update((state) => ({
        ...state,
        loading: false,
        tokens: response.data.tokens,
        availableScopes: response.data.available_scopes,
        error: null,
      }));
    } catch (error) {
      this.state.update((state) => ({
        ...state,
        loading: false,
        error: getApiErrorMessage(error, 'Workspace API tokens could not be loaded right now.'),
      }));
    }
  }

  async create(payload: CreateWorkspaceApiTokenPayload): Promise<CreatedWorkspaceApiToken> {
    this.state.update((state) => ({
      ...state,
      saving: true,
      error: null,
    }));

    try {
      const response = await firstValueFrom(this.api.createWorkspaceApiToken(payload));
      const createdToken = {
        token: response.data.token,
        plainTextToken: response.data.plain_text_token,
      };

      this.state.update((state) => ({
        ...state,
        saving: false,
        tokens: [response.data.token, ...state.tokens],
        availableScopes: response.data.available_scopes,
        createdToken,
        error: null,
      }));

      return createdToken;
    } catch (error) {
      const message = getApiErrorMessage(error, 'The workspace API token could not be created.');

      this.state.update((state) => ({
        ...state,
        saving: false,
        error: message,
      }));

      throw error;
    }
  }

  async revoke(tokenId: string): Promise<void> {
    this.state.update((state) => ({
      ...state,
      revokingIds: [...state.revokingIds, tokenId],
      error: null,
    }));

    try {
      await firstValueFrom(this.api.revokeWorkspaceApiToken(tokenId));

      this.state.update((state) => ({
        ...state,
        revokingIds: state.revokingIds.filter((current) => current !== tokenId),
        tokens: state.tokens.filter((token) => token.id !== tokenId),
        createdToken: state.createdToken?.token.id === tokenId ? null : state.createdToken,
      }));
    } catch (error) {
      this.state.update((state) => ({
        ...state,
        revokingIds: state.revokingIds.filter((current) => current !== tokenId),
        error: getApiErrorMessage(error, 'The workspace API token could not be revoked.'),
      }));

      throw error;
    }
  }

  clearCreatedToken(): void {
    this.state.update((state) => ({
      ...state,
      createdToken: null,
    }));
  }
}
