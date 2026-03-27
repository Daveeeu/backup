import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { runtimeConfig } from '../config/runtime-config';
import { ApiResponse } from '../http/api.models';
import {
  AgentItem,
  AgentCredentialItem,
  AgentCredentialPolicySummary,
  BackupArtifactItem,
  BackupJobItem,
  BackupPolicy,
  BackupPolicyPayload,
  ConnectionTestResult,
  DatabaseConnectionItem,
  DatabaseConnectionPayload,
  LegalDocumentCode,
  LegalDocumentStatusItem,
  ManagedStorageOnboardingState,
  RestoreJobItem,
  RestoreJobPayload,
  StorageMode,
  StorageModeAvailability,
  StorageTarget,
  StorageTargetPayload,
  WorkspaceFeatureKey,
  WorkspaceLegalAcceptanceStatus,
  WorkspaceSubscriptionSummary,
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

  getAgent(agentPublicId: string): Observable<ApiResponse<{ agent: AgentItem }>> {
    return this.http.get<ApiResponse<{ agent: AgentItem }>>(
      `${this.apiBaseUrl}/workspaces/current/agents/${agentPublicId}`,
    );
  }

  listAgentCredentials(agentPublicId: string): Observable<
    ApiResponse<{
      agent: AgentItem;
      credentials: AgentCredentialItem[];
      policy: AgentCredentialPolicySummary;
    }>
  > {
    return this.http.get<
      ApiResponse<{
        agent: AgentItem;
        credentials: AgentCredentialItem[];
        policy: AgentCredentialPolicySummary;
      }>
    >(`${this.apiBaseUrl}/workspaces/current/agents/${agentPublicId}/credentials`);
  }

  rotateAgentCredential(agentPublicId: string): Observable<
    ApiResponse<{
      agent: AgentItem;
      credential: AgentCredentialItem;
      plain_text_secret: string;
      policy: AgentCredentialPolicySummary;
    }>
  > {
    return this.http.post<
      ApiResponse<{
        agent: AgentItem;
        credential: AgentCredentialItem;
        plain_text_secret: string;
        policy: AgentCredentialPolicySummary;
      }>
    >(`${this.apiBaseUrl}/workspaces/current/agents/${agentPublicId}/credentials/rotate`, {});
  }

  revokeAgentCredential(
    agentPublicId: string,
    credentialPublicId: string,
    reason: string,
  ): Observable<
    ApiResponse<{
      agent: AgentItem;
      credential: AgentCredentialItem;
      policy: AgentCredentialPolicySummary;
    }>
  > {
    return this.http.post<
      ApiResponse<{
        agent: AgentItem;
        credential: AgentCredentialItem;
        policy: AgentCredentialPolicySummary;
      }>
    >(
      `${this.apiBaseUrl}/workspaces/current/agents/${agentPublicId}/credentials/${credentialPublicId}/revoke`,
      {
        reason,
      },
    );
  }

  getSubscriptionSummary(): Observable<
    ApiResponse<{ summary: WorkspaceSubscriptionSummary | null }>
  > {
    return this.http.get<ApiResponse<{ summary: WorkspaceSubscriptionSummary | null }>>(
      `${this.apiBaseUrl}/workspaces/current/subscription-summary`,
    );
  }

  listStorageTargets(): Observable<ApiResponse<{ storage_targets: StorageTarget[] }>> {
    return this.http.get<ApiResponse<{ storage_targets: StorageTarget[] }>>(
      `${this.apiBaseUrl}/workspaces/current/storage-targets`,
    );
  }

  getStorageModeAvailability(): Observable<ApiResponse<{ availability: StorageModeAvailability }>> {
    return this.http.get<ApiResponse<{ availability: StorageModeAvailability }>>(
      `${this.apiBaseUrl}/workspaces/current/storage-mode-availability`,
    );
  }

  getManagedStorageOnboardingState(): Observable<
    ApiResponse<{ onboarding: ManagedStorageOnboardingState }>
  > {
    return this.http.get<ApiResponse<{ onboarding: ManagedStorageOnboardingState }>>(
      `${this.apiBaseUrl}/workspaces/current/managed-storage/onboarding-state`,
    );
  }

  updateStorageModePreference(storageMode: StorageMode): Observable<
    ApiResponse<{
      current_workspace: unknown;
      availability: StorageModeAvailability;
      onboarding: ManagedStorageOnboardingState;
    }>
  > {
    return this.http.put<
      ApiResponse<{
        current_workspace: unknown;
        availability: StorageModeAvailability;
        onboarding: ManagedStorageOnboardingState;
      }>
    >(`${this.apiBaseUrl}/workspaces/current/storage-mode-preference`, {
      storage_mode: storageMode,
    });
  }

  createStorageTarget(
    payload: StorageTargetPayload,
  ): Observable<ApiResponse<{ storage_target: StorageTarget }>> {
    return this.http.post<ApiResponse<{ storage_target: StorageTarget }>>(
      `${this.apiBaseUrl}/workspaces/current/storage-targets`,
      payload,
    );
  }

  getRequiredLegalDocuments(
    featureKey: WorkspaceFeatureKey,
  ): Observable<ApiResponse<{ status: WorkspaceLegalAcceptanceStatus }>> {
    return this.http.get<ApiResponse<{ status: WorkspaceLegalAcceptanceStatus }>>(
      `${this.apiBaseUrl}/workspaces/current/legal-documents/required`,
      {
        params: {
          feature_key: featureKey,
        },
      },
    );
  }

  getLegalDocument(
    documentCode: LegalDocumentCode,
    options: { version?: string } = {},
  ): Observable<ApiResponse<{ document: LegalDocumentStatusItem }>> {
    let params = new HttpParams();

    if (options.version) {
      params = params.set('version', options.version);
    }

    return this.http.get<ApiResponse<{ document: LegalDocumentStatusItem }>>(
      `${this.apiBaseUrl}/workspaces/current/legal-documents/${documentCode}`,
      {
        params,
      },
    );
  }

  getLegalAcceptanceStatus(
    featureKey: WorkspaceFeatureKey,
  ): Observable<ApiResponse<{ status: WorkspaceLegalAcceptanceStatus }>> {
    return this.http.get<ApiResponse<{ status: WorkspaceLegalAcceptanceStatus }>>(
      `${this.apiBaseUrl}/workspaces/current/legal-acceptances`,
      {
        params: {
          feature_key: featureKey,
        },
      },
    );
  }

  acceptLegalDocuments(
    featureKey: WorkspaceFeatureKey,
    acceptedDocumentVersionIds: number[],
  ): Observable<
    ApiResponse<{
      status: WorkspaceLegalAcceptanceStatus;
      summary: WorkspaceSubscriptionSummary;
      storage_target: StorageTarget | null;
    }>
  > {
    return this.http.post<
      ApiResponse<{
        status: WorkspaceLegalAcceptanceStatus;
        summary: WorkspaceSubscriptionSummary;
        storage_target: StorageTarget | null;
      }>
    >(`${this.apiBaseUrl}/workspaces/current/legal-acceptances`, {
      feature_key: featureKey,
      accepted_document_version_ids: acceptedDocumentVersionIds,
      confirmed: true,
    });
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
    return this.http.get<ApiResponse<{ database_connections: DatabaseConnectionItem[] }>>(
      `${this.apiBaseUrl}/workspaces/current/database-connections`,
    );
  }

  createDatabaseConnection(
    payload: DatabaseConnectionPayload,
  ): Observable<ApiResponse<{ database_connection: DatabaseConnectionItem }>> {
    return this.http.post<ApiResponse<{ database_connection: DatabaseConnectionItem }>>(
      `${this.apiBaseUrl}/workspaces/current/database-connections`,
      payload,
    );
  }

  updateDatabaseConnection(
    databaseConnectionId: number,
    payload: DatabaseConnectionPayload,
  ): Observable<ApiResponse<{ database_connection: DatabaseConnectionItem }>> {
    return this.http.put<ApiResponse<{ database_connection: DatabaseConnectionItem }>>(
      `${this.apiBaseUrl}/workspaces/current/database-connections/${databaseConnectionId}`,
      payload,
    );
  }

  deleteDatabaseConnection(databaseConnectionId: number): Observable<ApiResponse<null>> {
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

  runBackupPolicy(backupPolicyId: number): Observable<ApiResponse<{ backup_job: BackupJobItem }>> {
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

  listBackupArtifacts(
    options: {
      limit?: number;
      backupJobId?: string;
      backupPolicyId?: number;
    } = {},
  ): Observable<ApiResponse<{ backup_artifacts: BackupArtifactItem[] }>> {
    let params = new HttpParams();

    if (options.limit) {
      params = params.set('limit', options.limit);
    }

    if (options.backupJobId) {
      params = params.set('backup_job_id', options.backupJobId);
    }

    if (options.backupPolicyId) {
      params = params.set('backup_policy_id', options.backupPolicyId);
    }

    return this.http.get<ApiResponse<{ backup_artifacts: BackupArtifactItem[] }>>(
      `${this.apiBaseUrl}/workspaces/current/backup-artifacts`,
      {
        params,
      },
    );
  }

  listRestoreJobs(
    options: {
      limit?: number;
      status?: string;
      backupArtifactId?: string;
      agentId?: number;
    } = {},
  ): Observable<ApiResponse<{ restore_jobs: RestoreJobItem[] }>> {
    let params = new HttpParams();

    if (options.limit) {
      params = params.set('limit', options.limit);
    }

    if (options.status) {
      params = params.set('status', options.status);
    }

    if (options.backupArtifactId) {
      params = params.set('backup_artifact_id', options.backupArtifactId);
    }

    if (options.agentId) {
      params = params.set('agent_id', options.agentId);
    }

    return this.http.get<ApiResponse<{ restore_jobs: RestoreJobItem[] }>>(
      `${this.apiBaseUrl}/workspaces/current/restore-jobs`,
      {
        params,
      },
    );
  }

  createRestoreJob(
    payload: RestoreJobPayload,
  ): Observable<ApiResponse<{ restore_job: RestoreJobItem }>> {
    return this.http.post<ApiResponse<{ restore_job: RestoreJobItem }>>(
      `${this.apiBaseUrl}/workspaces/current/restore-jobs`,
      payload,
    );
  }

  approveRestoreJob(
    restoreJobId: string,
    approvalNote: string | null,
  ): Observable<ApiResponse<{ restore_job: RestoreJobItem }>> {
    return this.http.post<ApiResponse<{ restore_job: RestoreJobItem }>>(
      `${this.apiBaseUrl}/workspaces/current/restore-jobs/${restoreJobId}/approve`,
      {
        approval_note: approvalNote,
      },
    );
  }

  rejectRestoreJob(
    restoreJobId: string,
    reason: string,
  ): Observable<ApiResponse<{ restore_job: RestoreJobItem }>> {
    return this.http.post<ApiResponse<{ restore_job: RestoreJobItem }>>(
      `${this.apiBaseUrl}/workspaces/current/restore-jobs/${restoreJobId}/reject`,
      {
        reason,
      },
    );
  }
}
