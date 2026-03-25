import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { runtimeConfig } from '../config/runtime-config';
import { ApiResponse } from '../http/api.models';
import {
  AgentItem,
  BackupJobItem,
  BackupPolicy,
  BackupPolicyPayload,
  ConnectionTestResult,
  DatabaseConnectionItem,
  DatabaseConnectionPayload,
  StorageTarget,
  StorageTargetPayload,
} from './workspace-resources.models';

@Injectable({
  providedIn: 'root',
})
export class WorkspaceResourcesApiService {
  private readonly http = inject(HttpClient);
  private readonly apiBaseUrl = runtimeConfig.apiBaseUrl;

  listAgents(): Observable<ApiResponse<{ agents: AgentItem[] }>> {
    return this.http.get<ApiResponse<{ agents: AgentItem[] }>>(
      `${this.apiBaseUrl}/workspaces/current/agents`,
    );
  }

  listStorageTargets(): Observable<ApiResponse<{ storage_targets: StorageTarget[] }>> {
    return this.http.get<ApiResponse<{ storage_targets: StorageTarget[] }>>(
      `${this.apiBaseUrl}/workspaces/current/storage-targets`,
    );
  }

  createStorageTarget(
    payload: StorageTargetPayload,
  ): Observable<ApiResponse<{ storage_target: StorageTarget }>> {
    return this.http.post<ApiResponse<{ storage_target: StorageTarget }>>(
      `${this.apiBaseUrl}/workspaces/current/storage-targets`,
      payload,
    );
  }

  updateStorageTarget(
    storageTargetId: number,
    payload: StorageTargetPayload,
  ): Observable<ApiResponse<{ storage_target: StorageTarget }>> {
    return this.http.put<ApiResponse<{ storage_target: StorageTarget }>>(
      `${this.apiBaseUrl}/workspaces/current/storage-targets/${storageTargetId}`,
      payload,
    );
  }

  deleteStorageTarget(storageTargetId: number): Observable<ApiResponse<null>> {
    return this.http.delete<ApiResponse<null>>(
      `${this.apiBaseUrl}/workspaces/current/storage-targets/${storageTargetId}`,
    );
  }

  testStorageTarget(
    storageTargetId: number,
  ): Observable<ApiResponse<{ result: ConnectionTestResult }>> {
    return this.http.post<ApiResponse<{ result: ConnectionTestResult }>>(
      `${this.apiBaseUrl}/workspaces/current/storage-targets/${storageTargetId}/test`,
      {},
    );
  }

  listDatabaseConnections(): Observable<
    ApiResponse<{ database_connections: DatabaseConnectionItem[] }>
  > {
    return this.http.get<
      ApiResponse<{ database_connections: DatabaseConnectionItem[] }>
    >(`${this.apiBaseUrl}/workspaces/current/database-connections`);
  }

  createDatabaseConnection(
    payload: DatabaseConnectionPayload,
  ): Observable<ApiResponse<{ database_connection: DatabaseConnectionItem }>> {
    return this.http.post<
      ApiResponse<{ database_connection: DatabaseConnectionItem }>
    >(`${this.apiBaseUrl}/workspaces/current/database-connections`, payload);
  }

  updateDatabaseConnection(
    databaseConnectionId: number,
    payload: DatabaseConnectionPayload,
  ): Observable<ApiResponse<{ database_connection: DatabaseConnectionItem }>> {
    return this.http.put<
      ApiResponse<{ database_connection: DatabaseConnectionItem }>
    >(
      `${this.apiBaseUrl}/workspaces/current/database-connections/${databaseConnectionId}`,
      payload,
    );
  }

  deleteDatabaseConnection(
    databaseConnectionId: number,
  ): Observable<ApiResponse<null>> {
    return this.http.delete<ApiResponse<null>>(
      `${this.apiBaseUrl}/workspaces/current/database-connections/${databaseConnectionId}`,
    );
  }

  testDatabaseConnection(
    databaseConnectionId: number,
  ): Observable<ApiResponse<{ result: ConnectionTestResult }>> {
    return this.http.post<ApiResponse<{ result: ConnectionTestResult }>>(
      `${this.apiBaseUrl}/workspaces/current/database-connections/${databaseConnectionId}/test`,
      {},
    );
  }

  listBackupPolicies(): Observable<ApiResponse<{ backup_policies: BackupPolicy[] }>> {
    return this.http.get<ApiResponse<{ backup_policies: BackupPolicy[] }>>(
      `${this.apiBaseUrl}/workspaces/current/backup-policies`,
    );
  }

  createBackupPolicy(
    payload: BackupPolicyPayload,
  ): Observable<ApiResponse<{ backup_policy: BackupPolicy }>> {
    return this.http.post<ApiResponse<{ backup_policy: BackupPolicy }>>(
      `${this.apiBaseUrl}/workspaces/current/backup-policies`,
      payload,
    );
  }

  updateBackupPolicy(
    backupPolicyId: number,
    payload: BackupPolicyPayload,
  ): Observable<ApiResponse<{ backup_policy: BackupPolicy }>> {
    return this.http.put<ApiResponse<{ backup_policy: BackupPolicy }>>(
      `${this.apiBaseUrl}/workspaces/current/backup-policies/${backupPolicyId}`,
      payload,
    );
  }

  deleteBackupPolicy(backupPolicyId: number): Observable<ApiResponse<null>> {
    return this.http.delete<ApiResponse<null>>(
      `${this.apiBaseUrl}/workspaces/current/backup-policies/${backupPolicyId}`,
    );
  }

  runBackupPolicy(
    backupPolicyId: number,
  ): Observable<ApiResponse<{ backup_job: BackupJobItem }>> {
    return this.http.post<ApiResponse<{ backup_job: BackupJobItem }>>(
      `${this.apiBaseUrl}/workspaces/current/backup-policies/${backupPolicyId}/run`,
      {},
    );
  }

  listBackupJobs(
    options: {
      limit?: number;
      backupPolicyId?: number;
    } = {},
  ): Observable<ApiResponse<{ backup_jobs: BackupJobItem[] }>> {
    let params = new HttpParams();

    if (options.limit) {
      params = params.set('limit', options.limit);
    }

    if (options.backupPolicyId) {
      params = params.set('backup_policy_id', options.backupPolicyId);
    }

    return this.http.get<ApiResponse<{ backup_jobs: BackupJobItem[] }>>(
      `${this.apiBaseUrl}/workspaces/current/backup-jobs`,
      {
        params,
      },
    );
  }
}
