export type WorkspaceRole = 'owner' | 'admin' | 'operator' | 'viewer';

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
  created_at: string;
  updated_at: string;
}

export interface AuthenticatedAccount {
  user: AuthUser;
  current_workspace: WorkspaceContext | null;
  memberships: WorkspaceMembership[];
}

export interface AuthPayload {
  token: string;
  token_type: string;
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
  token: string | null;
  account: AuthenticatedAccount | null;
}
