import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { runtimeConfig } from '../config/runtime-config';
import { ApiResponse } from '../http/api.models';
import { resolveBackendUrl } from '../http/backend-url.utils';
import {
  AuthPayload,
  AuthenticatedAccount,
  CreateWorkspaceApiTokenPayload,
  LoginPayload,
  MachineTokenScopeDefinition,
  RegisterPayload,
  SwitchWorkspacePayload,
  WorkspaceApiToken,
  WorkspaceContext,
} from './auth.models';

@Injectable({
  providedIn: 'root',
})
export class AuthApiService {
  private readonly http = inject(HttpClient);
  private readonly apiBaseUrl = runtimeConfig.apiBaseUrl;
  private readonly csrfCookieUrl = resolveBackendUrl('/sanctum/csrf-cookie');
  private readonly deviceName = `${runtimeConfig.appName} web`;

  csrfCookie(): Observable<string> {
    return this.http.get(this.csrfCookieUrl, {
      responseType: 'text',
    });
  }

  register(payload: RegisterPayload): Observable<ApiResponse<AuthPayload>> {
    return this.http.post<ApiResponse<AuthPayload>>(`${this.apiBaseUrl}/auth/register`, {
      ...payload,
      device_name: this.deviceName,
    });
  }

  login(payload: LoginPayload): Observable<ApiResponse<AuthPayload>> {
    return this.http.post<ApiResponse<AuthPayload>>(`${this.apiBaseUrl}/auth/login`, {
      ...payload,
      device_name: this.deviceName,
    });
  }

  logout(): Observable<ApiResponse<null>> {
    return this.http.post<ApiResponse<null>>(`${this.apiBaseUrl}/auth/logout`, {});
  }

  refreshSession(): Observable<ApiResponse<AuthPayload>> {
    return this.http.post<ApiResponse<AuthPayload>>(`${this.apiBaseUrl}/auth/session/refresh`, {});
  }

  me(): Observable<ApiResponse<{ account: AuthenticatedAccount }>> {
    return this.http.get<ApiResponse<{ account: AuthenticatedAccount }>>(
      `${this.apiBaseUrl}/auth/me`,
    );
  }

  currentWorkspace(): Observable<ApiResponse<{ current_workspace: WorkspaceContext | null }>> {
    return this.http.get<ApiResponse<{ current_workspace: WorkspaceContext | null }>>(
      `${this.apiBaseUrl}/workspaces/current`,
    );
  }

  switchWorkspace(
    payload: SwitchWorkspacePayload,
  ): Observable<ApiResponse<{ current_workspace: WorkspaceContext }>> {
    return this.http.put<ApiResponse<{ current_workspace: WorkspaceContext }>>(
      `${this.apiBaseUrl}/workspaces/current`,
      payload,
    );
  }

  listWorkspaceApiTokens(): Observable<
    ApiResponse<{
      tokens: WorkspaceApiToken[];
      available_scopes: MachineTokenScopeDefinition[];
    }>
  > {
    return this.http.get<
      ApiResponse<{
        tokens: WorkspaceApiToken[];
        available_scopes: MachineTokenScopeDefinition[];
      }>
    >(`${this.apiBaseUrl}/workspaces/current/api-tokens`);
  }

  createWorkspaceApiToken(payload: CreateWorkspaceApiTokenPayload): Observable<
    ApiResponse<{
      token: WorkspaceApiToken;
      plain_text_token: string;
      available_scopes: MachineTokenScopeDefinition[];
    }>
  > {
    return this.http.post<
      ApiResponse<{
        token: WorkspaceApiToken;
        plain_text_token: string;
        available_scopes: MachineTokenScopeDefinition[];
      }>
    >(`${this.apiBaseUrl}/workspaces/current/api-tokens`, payload);
  }

  revokeWorkspaceApiToken(tokenId: string): Observable<ApiResponse<null>> {
    return this.http.delete<ApiResponse<null>>(
      `${this.apiBaseUrl}/workspaces/current/api-tokens/${tokenId}`,
    );
  }
}
