export type ManagedStorageAcceptanceStatus = 'accepted' | 'pending' | 'missing' | 'not_required';
export type ManagedStorageUsageState = 'healthy' | 'warning' | 'exhausted' | 'empty';
export type ManagedStorageRetentionState =
  | 'healthy'
  | 'expiring'
  | 'expired'
  | 'purge_queued'
  | 'purge_failed';

export interface ManagedStorageMonitoringFilters {
  plan: string | null;
  acceptance_status: ManagedStorageAcceptanceStatus | null;
  usage_state: ManagedStorageUsageState | null;
  retention_status: ManagedStorageRetentionState | null;
  limit: number;
  window_days: number;
  days: number;
}

export interface ManagedStorageWorkspaceRow {
  workspace: {
    id: number;
    name: string;
    slug: string;
    created_at: string | null;
  };
  plan: {
    code: string;
    name: string;
  };
  activation_state:
    | 'plan_locked'
    | 'pending_legal'
    | 'awaiting_target'
    | 'quota_blocked'
    | 'active'
    | 'ready';
  managed_storage: {
    feature_enabled: boolean;
    active: boolean;
    target_ready: boolean;
    target: {
      id: number;
      name: string;
      provider: string;
      bucket: string;
      region: string;
      endpoint: string | null;
      prefix: string | null;
    } | null;
    quota_gb: number | null;
    quota_bytes: number | null;
    used_bytes: number;
    reserved_bytes: number;
    consumed_bytes: number;
    remaining_bytes: number | null;
    usage_percentage: number | null;
    usage_state: ManagedStorageUsageState;
    artifact_count: number;
    reserved_artifact_count: number;
    deleted_bytes: number;
    deleted_artifact_count: number;
    expiring_artifact_count: number;
    expired_artifact_count: number;
    purge_queued_count: number;
    purge_failed_count: number;
    retention_limit_days: number | null;
    retention_state: ManagedStorageRetentionState;
    last_recalculated_at: string | null;
  };
  legal: {
    status: ManagedStorageAcceptanceStatus;
    required_document_count: number;
    accepted_document_count: number;
    missing_document_codes: string[];
    last_accepted_at: string | null;
    last_accepted_by: {
      id: number;
      name: string;
      email: string;
    } | null;
  };
}

export interface ManagedStorageAcceptanceSummary {
  totals: {
    workspace_count: number;
    accepted_workspaces: number;
    pending_workspaces: number;
    missing_workspaces: number;
    not_required_workspaces: number;
  };
  documents: Array<{
    code: string;
    title: string;
    version: string;
    published_at: string | null;
    accepted_workspace_count: number;
    pending_workspace_count: number;
  }>;
  recent_acceptances?: Array<{
    workspace: {
      id: number | null;
      name: string | null;
      slug: string | null;
    };
    document_code: string | null;
    document_title: string | null;
    document_version: string | null;
    accepted_at: string | null;
    accepted_by: {
      id: number;
      name: string;
      email: string;
    } | null;
  }>;
}

export interface ManagedStorageOverview {
  generated_at: string;
  filters: Pick<
    ManagedStorageMonitoringFilters,
    'plan' | 'acceptance_status' | 'usage_state' | 'retention_status'
  >;
  stats: {
    monitored_workspaces: number;
    active_workspaces: number;
    pending_acceptance_workspaces: number;
    quota_warning_workspaces: number;
    retention_attention_workspaces: number;
    total_used_bytes: number;
    total_reserved_bytes: number;
    total_deleted_bytes: number;
    total_artifact_count: number;
  };
  plan_breakdown: Array<{
    plan_code: string;
    plan_name: string;
    workspace_count: number;
    active_workspace_count: number;
    used_bytes: number;
    reserved_bytes: number;
    deleted_bytes: number;
  }>;
  workspaces: ManagedStorageWorkspaceRow[];
  usage_leaderboard: ManagedStorageWorkspaceRow[];
  acceptance_summary: ManagedStorageAcceptanceSummary;
}

export interface ManagedStorageWorkspaceListResponse {
  filters: Pick<
    ManagedStorageMonitoringFilters,
    'plan' | 'acceptance_status' | 'usage_state' | 'retention_status'
  >;
  total: number;
  workspaces: ManagedStorageWorkspaceRow[];
}

export interface ManagedStorageArtifactRow {
  id: string;
  name: string;
  workspace: {
    id: number;
    name: string;
    slug: string;
  } | null;
  plan: {
    code: string;
    name: string;
  } | null;
  policy: {
    id: number;
    name: string;
  } | null;
  agent: {
    id: string;
    name: string;
  } | null;
  size_bytes: number;
  storage_path: string;
  retention_expires_at: string | null;
  uploaded_at: string | null;
  deleted_at: string | null;
  purge: {
    status: string | null;
    attempts: number;
    scheduled_at: string | null;
    requested_at: string | null;
    purged_at: string | null;
    last_error: string | null;
    deletion_reason: string | null;
    is_stale?: boolean;
  };
}

export interface ManagedStorageExpiringArtifactsResponse {
  window_days: number;
  summary: {
    expiring_artifact_count: number;
    expired_artifact_count: number;
  };
  artifacts: ManagedStorageArtifactRow[];
}

export interface ManagedStoragePurgeQueueResponse {
  summary: {
    queued_artifact_count: number;
    failed_artifact_count: number;
    stale_queued_artifact_count: number;
    next_scheduled_purge_at: string | null;
  };
  artifacts: ManagedStorageArtifactRow[];
}

export interface ManagedStorageAuditSummary {
  days: number;
  total_events: number;
  event_breakdown: Array<{
    event: string;
    count: number;
  }>;
  events: Array<{
    id: number;
    event: string;
    created_at: string | null;
    workspace: {
      id: number;
      name: string;
      slug: string;
    } | null;
    actor: {
      id: number;
      name: string;
      email: string;
    } | null;
    metadata: Record<string, unknown>;
  }>;
}
