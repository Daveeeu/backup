export type StorageTargetProvider = 's3' | 'minio';
export type StorageTargetSource = 'user_provided' | 'platform_managed';
export type StorageMode = 'customer_managed' | 'platform_managed';
export type DatabaseConnectionDriver = 'postgres' | 'mysql';
export type AgentStatus = 'pending' | 'active' | 'revoked' | 'offline';
export type AgentCredentialStatus = 'active' | 'superseded' | 'revoked' | 'expired';
export type WorkspaceSubscriptionStatus =
  | 'active'
  | 'trialing'
  | 'past_due'
  | 'canceled'
  | 'expired';
export type BackupScheduleType = 'manual' | 'cron';
export type BackupJobStatus =
  | 'pending'
  | 'dispatched'
  | 'running'
  | 'succeeded'
  | 'failed'
  | 'cancelled';
export type RestoreJobStatus =
  | 'requested'
  | 'approved'
  | 'running'
  | 'succeeded'
  | 'failed'
  | 'rejected';
export type BackupJobType =
  | 'backup_database'
  | 'test_connection'
  | 'verify_backup'
  | 'restore_database';
export type WorkspaceUsageMetricKey =
  | 'agents'
  | 'database_connections'
  | 'storage_targets'
  | 'active_backup_policies'
  | 'artifact_retention_days';
export type WorkspaceFeatureKey = 'managed_storage_enabled' | 'priority_support_placeholder';
export type LegalDocumentCode =
  | 'managed_storage_terms'
  | 'data_processing_notice'
  | 'retention_and_deletion_notice';
export type ManagedStorageDegradationMode = 'none' | 'read_only_existing_artifacts';

export interface LegalDocumentVersion {
  id: number;
  version: string;
  title: string;
  published_at: string | null;
  body_markdown: string | null;
  body_html: string | null;
}

export interface LegalDocumentAcceptance {
  accepted: boolean;
  accepted_at: string | null;
  accepted_version: string | null;
  ip_address: string | null;
  user_agent: string | null;
  accepted_by: {
    id: number;
    name: string;
    email: string;
  } | null;
}

export interface LegalDocumentStatusItem {
  code: LegalDocumentCode;
  required_for_feature: WorkspaceFeatureKey | null;
  current_version: LegalDocumentVersion | null;
  acceptance: LegalDocumentAcceptance;
}

export interface WorkspaceLegalAcceptanceStatus {
  feature_key: WorkspaceFeatureKey;
  all_required_accepted: boolean;
  required_document_count: number;
  accepted_document_count: number;
  accepted_document_codes: LegalDocumentCode[];
  missing_document_codes: LegalDocumentCode[];
  documents: LegalDocumentStatusItem[];
  last_accepted_at: string | null;
}

export interface StorageTarget {
  id: number;
  name: string;
  source: StorageTargetSource;
  is_platform_managed: boolean;
  is_mutable: boolean;
  provider: StorageTargetProvider;
  bucket: string;
  region: string;
  endpoint: string | null;
  prefix: string | null;
  is_default: boolean;
  has_access_key: boolean;
  has_secret_key: boolean;
  created_at: string;
  updated_at: string;
}

export interface DatabaseConnectionItem {
  id: number;
  name: string;
  driver: DatabaseConnectionDriver;
  host: string;
  port: number;
  database: string;
  username: string;
  ssl_mode: string | null;
  has_password: boolean;
  created_at: string;
  updated_at: string;
}

export interface AgentItem {
  id: string;
  internal_id: number;
  name: string;
  status: AgentStatus;
  fingerprint?: string | null;
  hostname: string | null;
  platform: string | null;
  version: string | null;
  labels?: Record<string, string>;
  workspace?: {
    id: number;
    name: string;
    slug: string;
  } | null;
  identity?: {
    id: string;
    key_algorithm: string;
    fingerprint: string;
    last_used_at: string | null;
  } | null;
  registered_at?: string | null;
  last_seen_at: string | null;
  revoked_at?: string | null;
  created_at?: string;
  updated_at?: string;
}

export interface AgentCredentialItem {
  id: string;
  status: AgentCredentialStatus;
  is_currently_usable: boolean;
  key_algorithm: string;
  fingerprint: string;
  issued_via: string;
  rotated_from_credential_id: string | null;
  replacement_credential_id: string | null;
  issued_at: string | null;
  last_used_at: string | null;
  expires_at: string | null;
  revoked_at: string | null;
  revocation_reason: string | null;
  created_at: string | null;
  updated_at: string | null;
}

export interface AgentCredentialPolicySummary {
  max_active_credentials: number;
  active_credential_count: number;
  can_issue_replacement: boolean;
  pending_cutover: boolean;
  latest_issued_credential_id: string | null;
}

export interface BackupPolicy {
  id: number;
  name: string;
  backup_type: 'full';
  schedule_type: BackupScheduleType;
  cron_expression: string | null;
  retention_days: number;
  storage_mode: StorageMode | null;
  compression_enabled: boolean;
  encryption_enabled: boolean;
  is_active: boolean;
  last_dispatched_at: string | null;
  agent?: {
    id: number;
    public_id: string;
    name: string;
    status: AgentStatus;
  };
  database_connection?: {
    id: number;
    name: string;
    driver: DatabaseConnectionDriver;
    host: string;
    database: string;
  };
  storage_target?: {
    id: number;
    name: string;
    source: StorageTargetSource;
    is_platform_managed: boolean;
    provider: StorageTargetProvider;
    bucket: string;
    prefix: string | null;
  };
  created_at: string;
  updated_at: string;
}

export interface BackupJobAttempt {
  id: number;
  attempt_number: number;
  status: BackupJobStatus;
  progress_percentage: number;
  status_message: string | null;
  started_at: string | null;
  completed_at: string | null;
  failed_at: string | null;
}

export interface BackupJobItem {
  id: string;
  status: BackupJobStatus;
  job_type: BackupJobType;
  progress_percentage: number;
  managed_storage_reserved_bytes?: number;
  managed_storage_reservation_source?: string | null;
  status_message: string | null;
  error_message: string | null;
  result: Record<string, unknown>;
  policy?: {
    id: number;
    name: string;
    backup_type: 'full';
  } | null;
  agent?: {
    id: string;
    name: string;
    status: AgentStatus;
  };
  attempts?: BackupJobAttempt[];
  queued_at: string | null;
  dispatched_at: string | null;
  started_at: string | null;
  last_heartbeat_at: string | null;
  managed_storage_reserved_at?: string | null;
  managed_storage_reservation_released_at?: string | null;
  completed_at: string | null;
  failed_at: string | null;
  cancelled_at: string | null;
  created_at: string;
  updated_at: string;
}

export interface BackupArtifactItem {
  id: string;
  name: string;
  storage_source: StorageTargetSource;
  storage_mode?: 'customer_managed' | 'platform_managed';
  storage_provider: string;
  storage_bucket: string;
  storage_region: string | null;
  storage_endpoint: string | null;
  storage_path: string;
  size_bytes: number;
  checksum_sha256: string;
  compression_algorithm: string | null;
  encryption_algorithm: string | null;
  encryption_version: string | null;
  metadata: Record<string, unknown>;
  job?: {
    id: string;
    status: BackupJobStatus;
    job_type: BackupJobType;
  } | null;
  policy?: {
    id: number;
    name: string;
  } | null;
  agent?: {
    id: string;
    name: string;
  } | null;
  uploaded_at: string | null;
  retention_expires_at: string | null;
  purge_scheduled_at?: string | null;
  deleted_at?: string | null;
  created_at: string;
  updated_at: string;
}

export interface RestoreTargetItem {
  id: string;
  name: string;
  driver: DatabaseConnectionDriver;
  host: string;
  port: number;
  maintenance_database: string | null;
  database: string;
  username: string;
  ssl_mode: string | null;
  overwrite_existing: boolean;
  metadata: Record<string, unknown>;
}

export interface RestoreJobItem {
  id: string;
  status: RestoreJobStatus;
  progress_percentage: number;
  target_mode: string;
  overwrite_existing: boolean;
  request_note: string | null;
  approval_note: string | null;
  rejection_reason: string | null;
  status_message: string | null;
  error_message: string | null;
  result: Record<string, unknown>;
  log_excerpt: string | null;
  backup_artifact?: BackupArtifactItem | null;
  restore_target?: RestoreTargetItem | null;
  agent?: {
    id: string;
    internal_id: number;
    name: string;
    status: AgentStatus;
  } | null;
  requested_by?: {
    id: number;
    name: string;
    email: string;
  } | null;
  approved_by?: {
    id: number;
    name: string;
    email: string;
  } | null;
  rejected_by?: {
    id: number;
    name: string;
    email: string;
  } | null;
  execution_job?: {
    id: string;
    status: BackupJobStatus;
    job_type: BackupJobType;
    progress_percentage: number;
    status_message: string | null;
    error_message: string | null;
  } | null;
  requested_at: string | null;
  approved_at: string | null;
  rejected_at: string | null;
  started_at: string | null;
  completed_at: string | null;
  failed_at: string | null;
  created_at: string;
  updated_at: string;
}

export interface WorkspaceUsageMetric {
  key: WorkspaceUsageMetricKey;
  label: string;
  description: string;
  unit: 'count' | 'days';
  current: number;
  limit: number | null;
  remaining: number | null;
  reached: boolean;
  utilization_percentage: number | null;
}

export interface WorkspaceSubscriptionSummary {
  workspace_id: number;
  plan: {
    code: string;
    name: string;
    description: string;
    currency: string | null;
    price_monthly_amount: number;
    is_free: boolean;
    features: Partial<Record<WorkspaceFeatureKey, boolean>>;
    limits: Record<string, number | string | null>;
    capabilities?: {
      features: Partial<Record<WorkspaceFeatureKey, boolean>>;
      limits: Record<string, number | string | null>;
    };
  };
  subscription: {
    status: WorkspaceSubscriptionStatus | string;
    status_label?: string;
    managed_storage_write_access?: boolean;
    current_period_start: string | null;
    current_period_end: string | null;
    trial_ends_at: string | null;
  };
  usage: WorkspaceUsageMetric[];
  limit_state: {
    has_reached_limit: boolean;
    reached_metrics: WorkspaceUsageMetricKey[];
  };
  enabled_features: WorkspaceFeatureKey[];
  available_features?: WorkspaceFeatureKey[];
  managed_storage: {
    plan_feature_enabled?: boolean;
    subscription_status?: WorkspaceSubscriptionStatus | string;
    subscription_status_label?: string;
    subscription_allows_writes?: boolean;
    available: boolean;
    configured: boolean;
    ready: boolean;
    quota_gb: number | null;
    quota_bytes: number | null;
    usage_bytes: number;
    reserved_bytes?: number;
    consumed_bytes?: number;
    remaining_bytes: number | null;
    artifact_count?: number;
    reserved_artifact_count?: number;
    deleted_bytes?: number;
    deleted_artifact_count?: number;
    storage_mode?: string;
    last_recalculated_at?: string | null;
    usage_percentage: number | null;
    retention_limit_days: number | null;
    requires_terms_acceptance: boolean;
    degradation?: {
      active: boolean;
      mode: ManagedStorageDegradationMode;
      reason: string | null;
      allows_existing_artifacts: boolean;
      allows_new_backups: boolean;
      status_label: string;
      summary: string | null;
    };
    legal: WorkspaceLegalAcceptanceStatus;
    terms: {
      version: string | null;
      title?: string | null;
      document_uri: string | null;
      accepted: boolean;
      accepted_version: string | null;
      accepted_at: string | null;
      accepted_by: {
        id: number;
        name: string;
        email: string;
      } | null;
    };
    target: {
      id: number;
      name: string;
      provider: StorageTargetProvider;
      bucket: string;
      region: string;
      endpoint: string | null;
      prefix: string | null;
      source: StorageTargetSource;
    } | null;
  };
  upgrade: {
    billing_enabled: boolean;
    title: string;
    description: string;
    cta_label: string;
  };
}

export interface StorageModeAvailabilityItem {
  mode: StorageMode;
  label: string;
  description: string;
  plan_feature_enabled?: boolean;
  available: boolean;
  eligible: boolean;
  ready: boolean;
  blocked_reason: string | null;
  configured?: boolean;
  subscription_status?: WorkspaceSubscriptionStatus | string;
  subscription_allows_writes?: boolean;
  requires_legal_acceptance?: boolean;
  degradation?: WorkspaceSubscriptionSummary['managed_storage']['degradation'];
  target_count: number;
  default_target_id: number | null;
  quota_bytes?: number | null;
  usage_bytes?: number;
  reserved_bytes?: number;
  remaining_bytes?: number | null;
  retention_limit_days?: number | null;
}

export interface StorageModeAvailability {
  default_storage_mode: StorageMode;
  modes: Record<StorageMode, StorageModeAvailabilityItem>;
}

export interface ManagedStorageOnboardingState {
  default_storage_mode: StorageMode;
  feature_enabled: boolean;
  plan_feature_enabled?: boolean;
  available: boolean;
  configured: boolean;
  subscription_status?: WorkspaceSubscriptionStatus | string;
  subscription_status_label?: string;
  subscription_allows_writes?: boolean;
  legal_accepted: boolean;
  ready: boolean;
  quota_gb: number | null;
  quota_bytes: number | null;
  usage_bytes: number;
  remaining_bytes: number | null;
  usage_percentage: number | null;
  retention_limit_days: number | null;
  requires_terms_acceptance: boolean;
  blocked_reason: string | null;
  degradation?: WorkspaceSubscriptionSummary['managed_storage']['degradation'];
  legal: WorkspaceLegalAcceptanceStatus;
  terms: WorkspaceSubscriptionSummary['managed_storage']['terms'];
  target: WorkspaceSubscriptionSummary['managed_storage']['target'];
  storage_notice: {
    title: string;
    summary: string;
  };
  deletion_notice: {
    title: string;
    summary: string;
  };
}

export interface StorageTargetPayload {
  name: string;
  provider: StorageTargetProvider;
  bucket: string;
  region: string;
  endpoint: string | null;
  access_key?: string;
  secret_key?: string;
  prefix: string | null;
  is_default: boolean;
}

export interface DatabaseConnectionPayload {
  name: string;
  driver: DatabaseConnectionDriver;
  host: string;
  port: number;
  database: string;
  username: string;
  password?: string;
  ssl_mode: string | null;
}

export interface BackupPolicyPayload {
  name: string;
  agent_id: number;
  database_connection_id: number;
  storage_target_id: number;
  storage_mode: StorageMode;
  backup_type: 'full';
  schedule_type: BackupScheduleType;
  cron_expression: string | null;
  retention_days: number;
  compression_enabled: boolean;
  encryption_enabled: boolean;
  is_active: boolean;
}

export interface RestoreJobPayload {
  backup_artifact_id: string;
  agent_id: number;
  target_name: string;
  target_host: string;
  target_port: number;
  target_database: string;
  maintenance_database: string | null;
  target_username: string;
  target_password: string;
  target_ssl_mode: string | null;
  request_note: string | null;
  confirm_fresh_database: true;
}

export interface ConnectionTestResult {
  message: string;
}
