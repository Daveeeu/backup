import { Injectable, computed, inject, signal } from '@angular/core';
import { Router } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { NotificationService } from '../notifications/notification.service';
import { AuthApiService } from './auth.api';
import {
  AuthPayload,
  AuthSessionState,
  AuthenticatedAccount,
  LoginPayload,
  PlatformAccess,
  PlatformScope,
  RegisterPayload,
  WorkspaceContext,
  WorkspaceMembership,
} from './auth.models';

const storageKey = 'backup-platform.auth-token';

const emptyPlatformAccess: PlatformAccess = {
  internal: false,
  role: null,
  role_label: null,
  scopes: [],
};

@Injectable({
  providedIn: 'root',
})
export class AuthSessionService {
  private readonly api = inject(AuthApiService);
  private readonly router = inject(Router);
  private readonly notifications = inject(NotificationService);

  private initializePromise: Promise<void> | null = null;

  private readonly state = signal<AuthSessionState>({
    initialized: false,
    restoring: true,
    workspaceSwitching: false,
    token: null,
    account: null,
  });

  readonly session = this.state.asReadonly();
  readonly ready = computed(() => this.state().initialized);
  readonly restoring = computed(() => this.state().restoring);
  readonly isAuthenticated = computed(
    () => this.state().token !== null && this.state().account !== null,
  );
  readonly token = computed(() => this.state().token);
  readonly account = computed(() => this.state().account);
  readonly user = computed(() => this.state().account?.user ?? null);
  readonly platformAccess = computed<PlatformAccess>(
    () => this.state().account?.user.platform_access ?? emptyPlatformAccess,
  );
  readonly platformRole = computed(() => this.state().account?.user.platform_role ?? null);
  readonly currentWorkspace = computed(() => this.state().account?.current_workspace ?? null);
  readonly memberships = computed(() => this.state().account?.memberships ?? []);
  readonly workspaceSwitching = computed(() => this.state().workspaceSwitching);

  hasPlatformScope(scope: PlatformScope): boolean {
    const scopes = this.platformAccess().scopes;

    return scopes.includes('internal_admin') || scopes.includes(scope);
  }

  hasAnyPlatformScope(scopes: PlatformScope[]): boolean {
    return scopes.some((scope) => this.hasPlatformScope(scope));
  }

  initialize(): Promise<void> {
    if (this.initializePromise) {
      return this.initializePromise;
    }

    this.initializePromise = this.restoreSession().finally(() => {
      this.initializePromise = null;
    });

    return this.initializePromise;
  }

  async register(payload: RegisterPayload): Promise<AuthenticatedAccount> {
    const response = await firstValueFrom(this.api.register(payload));
    this.applyAuthenticatedPayload(response.data);

    return response.data.account;
  }

  async login(payload: LoginPayload): Promise<AuthenticatedAccount> {
    const response = await firstValueFrom(this.api.login(payload));
    this.applyAuthenticatedPayload(response.data);

    return response.data.account;
  }

  async logout(redirect = true): Promise<void> {
    try {
      if (this.token()) {
        await firstValueFrom(this.api.logout());
      }
    } catch {
      // Local sign-out still needs to happen even if the API is unavailable.
    } finally {
      this.clearLocalSession();

      if (redirect) {
        await this.router.navigate(['/auth/login']);
      }
    }
  }

  async refreshAccount(): Promise<AuthenticatedAccount | null> {
    if (!this.token()) {
      return null;
    }

    const response = await firstValueFrom(this.api.me());
    this.patchAccount(response.data.account);

    return response.data.account;
  }

  async setCurrentWorkspace(workspaceId: string): Promise<WorkspaceContext> {
    const activeWorkspace = this.currentWorkspace()?.workspace.id;

    if (!workspaceId || workspaceId === activeWorkspace) {
      return this.currentWorkspace() as WorkspaceContext;
    }

    this.state.update((state) => ({
      ...state,
      workspaceSwitching: true,
    }));

    try {
      const response = await firstValueFrom(
        this.api.switchWorkspace({ workspace_id: workspaceId }),
      );

      this.patchCurrentWorkspace(response.data.current_workspace);

      return response.data.current_workspace;
    } finally {
      this.state.update((state) => ({
        ...state,
        workspaceSwitching: false,
      }));
    }
  }

  async handleUnauthorized(): Promise<void> {
    if (!this.token()) {
      return;
    }

    this.clearLocalSession();
    this.notifications.warning(
      'Session expired',
      'Sign in again to continue managing your workspaces.',
    );

    await this.router.navigate(['/auth/login']);
  }

  private async restoreSession(): Promise<void> {
    const token = this.readStoredToken();

    if (!token) {
      this.state.set({
        initialized: true,
        restoring: false,
        workspaceSwitching: false,
        token: null,
        account: null,
      });

      return;
    }

    this.state.update((state) => ({
      ...state,
      token,
      restoring: true,
    }));

    try {
      const response = await firstValueFrom(this.api.me());

      this.state.set({
        initialized: true,
        restoring: false,
        workspaceSwitching: false,
        token,
        account: response.data.account,
      });
    } catch {
      this.clearLocalSession();
    }
  }

  private applyAuthenticatedPayload(payload: AuthPayload): void {
    this.persistToken(payload.token);

    this.state.set({
      initialized: true,
      restoring: false,
      workspaceSwitching: false,
      token: payload.token,
      account: payload.account,
    });
  }

  private patchAccount(account: AuthenticatedAccount): void {
    this.state.update((state) => ({
      ...state,
      initialized: true,
      restoring: false,
      account,
    }));
  }

  private patchCurrentWorkspace(currentWorkspace: WorkspaceContext): void {
    this.state.update((state) => ({
      ...state,
      account: state.account
        ? {
            ...state.account,
            current_workspace: currentWorkspace,
            memberships: this.mergeMemberships(state.account.memberships, currentWorkspace),
          }
        : state.account,
    }));
  }

  private mergeMemberships(
    memberships: WorkspaceMembership[],
    currentWorkspace: WorkspaceContext,
  ): WorkspaceMembership[] {
    return memberships.map((membership) =>
      membership.workspace?.id === currentWorkspace.workspace.id
        ? {
            ...membership,
            role: currentWorkspace.role,
            workspace: currentWorkspace.workspace,
          }
        : membership,
    );
  }

  private clearLocalSession(initialized = true): void {
    this.persistToken(null);

    this.state.set({
      initialized,
      restoring: false,
      workspaceSwitching: false,
      token: null,
      account: null,
    });
  }

  private persistToken(token: string | null): void {
    const storage = this.storage();

    if (!storage) {
      return;
    }

    if (token) {
      storage.setItem(storageKey, token);
      return;
    }

    storage.removeItem(storageKey);
  }

  private readStoredToken(): string | null {
    return this.storage()?.getItem(storageKey) ?? null;
  }

  private storage(): Storage | null {
    try {
      return typeof window === 'undefined' ? null : window.localStorage;
    } catch {
      return null;
    }
  }
}
