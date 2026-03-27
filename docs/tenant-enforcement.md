# Tenant Enforcement

## Goal

- Apply workspace isolation below controller and policy level.
- Make accidental cross-workspace Eloquent queries fail closed for workspace-owned models.
- Preserve explicit escape hatches for internal and admin endpoints.

## Request lifecycle

- `workspace.context` middleware resolves the authenticated user's current workspace into a request-scoped [`CurrentWorkspaceContext`](/Users/jandl.david/Developer/backup/apps/api/app/Application/Workspaces/Support/CurrentWorkspaceContext.php).
- The middleware stores the context and resolved workspace on the request attributes so controllers and services can read the same object.
- If the user has no valid `current_workspace_id`, the context stays empty and workspace-bound endpoints still return `409 No active workspace selected`.
- Internal routes use `workspace.context:bypass` so platform monitoring can query across all workspaces without fighting tenant scopes.

## Model enforcement

- Workspace-owned models use [`BelongsToWorkspace`](/Users/jandl.david/Developer/backup/apps/api/app/Models/Concerns/BelongsToWorkspace.php).
- The trait registers [`CurrentWorkspaceScope`](/Users/jandl.david/Developer/backup/apps/api/app/Models/Scopes/CurrentWorkspaceScope.php).
- When the current workspace context is active, Eloquent automatically adds `where <table>.workspace_id = <current_workspace_id>`.
- Current coverage includes:
  - `Agent`
  - `AgentRegistration`
  - `AuditLog`
  - `BackupArtifact`
  - `BackupJob`
  - `BackupPolicy`
  - `DatabaseConnection`
  - `RestoreJob`
  - `RestoreTarget`
  - `SecretReference`
  - `StorageTarget`
  - `StorageUsageEvent`
  - `WorkspaceFeatureConsent`
  - `WorkspaceLegalAcceptance`
  - `WorkspaceStorageUsage`

## Escape hatches

- Route-level bypass: internal platform endpoints use `workspace.context:bypass`.
- Query-level bypass:
  - `Model::withoutGlobalScope(CurrentWorkspaceScope::class)`
  - `WorkspaceScopedModel::runWithoutWorkspaceScope(fn () => ...)`
- Use bypass only for internal monitoring, cross-workspace maintenance, or controlled backoffice workflows.

## Controller and policy usage

- Controllers still authorize against the current workspace or resolved resource.
- Global scope is an additional safety net, not a replacement for authorization.
- Shared policy helpers in [`AuthorizesWorkspaceAccess`](/Users/jandl.david/Developer/backup/apps/api/app/Policies/Concerns/AuthorizesWorkspaceAccess.php) keep role checks consistent after the scope change.

## Performance notes

- The scope adds a single indexed `workspace_id` predicate to affected queries.
- Existing relation-based queries continue to work; direct model lookups now fail closed by default.
- Internal routes bypass the scope to avoid double-filtering multi-workspace monitoring queries.
