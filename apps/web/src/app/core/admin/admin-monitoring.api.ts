import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { runtimeConfig } from '../config/runtime-config';
import { ApiResponse } from '../http/api.models';
import {
  ManagedStorageAcceptanceSummary,
  ManagedStorageAuditSummary,
  ManagedStorageExpiringArtifactsResponse,
  ManagedStorageMonitoringFilters,
  ManagedStorageOverview,
  ManagedStoragePurgeQueueResponse,
  ManagedStorageWorkspaceListResponse,
} from './admin-monitoring.models';

@Injectable({
  providedIn: 'root',
})
export class AdminMonitoringApiService {
  private readonly http = inject(HttpClient);
  private readonly apiBaseUrl = runtimeConfig.apiBaseUrl;

  getOverview(
    filters: ManagedStorageMonitoringFilters,
  ): Observable<ApiResponse<{ overview: ManagedStorageOverview }>> {
    return this.http.get<ApiResponse<{ overview: ManagedStorageOverview }>>(
      `${this.apiBaseUrl}/internal/managed-storage/overview`,
      {
        params: this.buildParams(filters),
      },
    );
  }

  listWorkspaces(
    filters: ManagedStorageMonitoringFilters,
  ): Observable<ApiResponse<ManagedStorageWorkspaceListResponse>> {
    return this.http.get<ApiResponse<ManagedStorageWorkspaceListResponse>>(
      `${this.apiBaseUrl}/internal/managed-storage/workspaces`,
      {
        params: this.buildParams(filters),
      },
    );
  }

  getAcceptanceSummary(
    filters: ManagedStorageMonitoringFilters,
  ): Observable<ApiResponse<{ summary: ManagedStorageAcceptanceSummary }>> {
    return this.http.get<ApiResponse<{ summary: ManagedStorageAcceptanceSummary }>>(
      `${this.apiBaseUrl}/internal/managed-storage/acceptance-summary`,
      {
        params: this.buildParams(filters),
      },
    );
  }

  getAuditSummary(
    filters: ManagedStorageMonitoringFilters,
  ): Observable<ApiResponse<{ summary: ManagedStorageAuditSummary }>> {
    return this.http.get<ApiResponse<{ summary: ManagedStorageAuditSummary }>>(
      `${this.apiBaseUrl}/internal/managed-storage/audit-summary`,
      {
        params: this.buildParams(filters),
      },
    );
  }

  getExpiringArtifacts(
    filters: ManagedStorageMonitoringFilters,
  ): Observable<ApiResponse<ManagedStorageExpiringArtifactsResponse>> {
    return this.http.get<ApiResponse<ManagedStorageExpiringArtifactsResponse>>(
      `${this.apiBaseUrl}/internal/managed-storage/expiring-artifacts`,
      {
        params: this.buildParams(filters),
      },
    );
  }

  getPurgeQueue(
    filters: ManagedStorageMonitoringFilters,
  ): Observable<ApiResponse<ManagedStoragePurgeQueueResponse>> {
    return this.http.get<ApiResponse<ManagedStoragePurgeQueueResponse>>(
      `${this.apiBaseUrl}/internal/managed-storage/purge-queue`,
      {
        params: this.buildParams(filters),
      },
    );
  }

  private buildParams(filters: ManagedStorageMonitoringFilters): HttpParams {
    let params = new HttpParams()
      .set('limit', String(filters.limit))
      .set('window_days', String(filters.window_days))
      .set('days', String(filters.days));

    if (filters.plan) {
      params = params.set('plan', filters.plan);
    }

    if (filters.acceptance_status) {
      params = params.set('acceptance_status', filters.acceptance_status);
    }

    if (filters.usage_state) {
      params = params.set('usage_state', filters.usage_state);
    }

    if (filters.retention_status) {
      params = params.set('retention_status', filters.retention_status);
    }

    return params;
  }
}
