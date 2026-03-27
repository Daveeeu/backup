export type WorkspaceRole = 'owner' | 'admin' | 'operator' | 'viewer';
export type PlatformRole = 'platform_admin' | 'platform_ops' | 'platform_compliance';
export type PlatformScope =
  | 'internal_admin'
  | 'managed_storage.read'
  | 'managed_storage.ops'
  | 'managed_storage.compliance';
export type MachineTokenAbility = 'workspace.read' | 'workspace.write';

export interface PlatformAccess {
  internal: boolean;
  role: PlatformRole | null;
  role_label: string | null;
  scopes: PlatformScope[];
}

export interface WorkspaceSubscription {
  id?: string;
  status?: string;
  starts_at?: string | null;
  ends_at?: string | null;
  trial_ends_at?: string | null;
  plan?: {
    id?: string;
    code?: string;
    name?: string;
  } | null;
}

export interface Workspace {
  id: string;
  name: string;
  slug: string;
  settings: Record<string, unknown> | null;
  subscription?: WorkspaceSubscription | null;
  created_at: string;
  updated_at: string;
}

export interface WorkspaceContext {
  role: WorkspaceRole;
  workspace: Workspace;
}

export interface WorkspaceMembership {
  id: string;
  role: WorkspaceRole;
  joined_at: string;
  workspace?: Workspace;
}

export interface AuthUser {
  id: string;
  name: string;
  email: string;
  email_verified_at: string | null;
  two_factor_enabled: boolean;
  platform_role: PlatformRole | null;
  platform_access: PlatformAccess;
  created_at: string;
  updated_at: string;
}

export interface AuthenticatedAccount {
  user: AuthUser;
  current_workspace: WorkspaceContext | null;
  memberships: WorkspaceMembership[];
}

export interface AuthPayload {
  account: AuthenticatedAccount;
}

export interface RegisterPayload {
  name: string;
  email: string;
  workspace_name: string;
  password: string;
  password_confirmation: string;
}

export interface LoginPayload {
  email: string;
  password: string;
}

export interface SwitchWorkspacePayload {
  workspace_id: string;
}

export interface AuthSessionState {
  initialized: boolean;
  restoring: boolean;
  workspaceSwitching: boolean;
  account: AuthenticatedAccount | null;
}

export interface MachineTokenScopeDefinition {
  value: MachineTokenAbility;
  label: string;
  description: string;
  recommended: boolean;
}

export interface WorkspaceApiToken {
  id: string;
  name: string;
  abilities: MachineTokenAbility[];
  scope_labels: string[];
  scope_descriptions: string[];
  last_used_at: string | null;
  expires_at: string | null;
  is_expired: boolean;
  created_at: string;
  updated_at: string;
}

export interface CreateWorkspaceApiTokenPayload {
  name: string;
  abilities: MachineTokenAbility[];
  expires_in_days?: number | null;
}
