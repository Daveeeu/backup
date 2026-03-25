import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { runtimeConfig } from '../config/runtime-config';
import { ApiResponse } from '../http/api.models';
import {
  AuthPayload,
  AuthenticatedAccount,
  LoginPayload,
  RegisterPayload,
  SwitchWorkspacePayload,
  WorkspaceContext,
} from './auth.models';

@Injectable({
  providedIn: 'root',
})
export class AuthApiService {
  private readonly http = inject(HttpClient);
  private readonly apiBaseUrl = runtimeConfig.apiBaseUrl;
  private readonly deviceName = `${runtimeConfig.appName} web`;

  register(payload: RegisterPayload): Observable<ApiResponse<AuthPayload>> {
    return this.http.post<ApiResponse<AuthPayload>>(
      `${this.apiBaseUrl}/auth/register`,
      {
        ...payload,
        device_name: this.deviceName,
      },
    );
  }

  login(payload: LoginPayload): Observable<ApiResponse<AuthPayload>> {
    return this.http.post<ApiResponse<AuthPayload>>(
      `${this.apiBaseUrl}/auth/login`,
      {
        ...payload,
        device_name: this.deviceName,
      },
    );
  }

  logout(): Observable<ApiResponse<null>> {
    return this.http.post<ApiResponse<null>>(
      `${this.apiBaseUrl}/auth/logout`,
      {},
    );
  }

  me(): Observable<ApiResponse<{ account: AuthenticatedAccount }>> {
    return this.http.get<ApiResponse<{ account: AuthenticatedAccount }>>(
      `${this.apiBaseUrl}/auth/me`,
    );
  }

  currentWorkspace(): Observable<
    ApiResponse<{ current_workspace: WorkspaceContext | null }>
  > {
    return this.http.get<
      ApiResponse<{ current_workspace: WorkspaceContext | null }>
    >(`${this.apiBaseUrl}/workspaces/current`);
  }

  switchWorkspace(
    payload: SwitchWorkspacePayload,
  ): Observable<ApiResponse<{ current_workspace: WorkspaceContext }>> {
    return this.http.put<ApiResponse<{ current_workspace: WorkspaceContext }>>(
      `${this.apiBaseUrl}/workspaces/current`,
      payload,
    );
  }
}
