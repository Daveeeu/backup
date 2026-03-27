# Tenant Enforcement

## Goal

- Apply workspace isolation below controller and policy level.
- Make accidental cross-workspace Eloquent queries fail closed for workspace-owned models.
- Preserve explicit escape hatches for internal and admin endpoints.

## Request lifecycle

- `workspace.context` middleware resolves the authenticated user's current workspace into a request-scoped [`CurrentWorkspaceContext`](/Users/jandl.david/Developer/backup/apps/api/app/Application/Workspaces/Support/CurrentWorkspaceContext.php).
- The middleware stores the context and resolved workspace on the request attributes so controllers and services can read the same object.
- If the user has no valid `current_workspace_id`, the context stays empty and workspace-bound endpoints still return `409 No active workspace selected`.
- Internal routes use `workspace.context:bypass,<reason>` so platform monitoring can query across all workspaces without fighting tenant scopes.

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
  - `WorkspaceMember`
  - `WorkspaceFeatureConsent`
  - `WorkspaceLegalAcceptance`
  - `WorkspaceSubscription`
  - `WorkspaceStorageUsage`

## Query pattern

- Default rule:
  - use `BelongsToWorkspace` on every workspace-owned model
  - query through the scoped model directly
- Explicit workspace-bound queries should use:
  - `Model::query()->forWorkspace($workspaceId)`
  - [`WorkspaceQueryGuard`](/Users/jandl.david/Developer/backup/apps/api/app/Application/Workspaces/Support/WorkspaceQueryGuard.php) `->ensureWorkspace($workspace, 'operation name')`
- Raw query / query-builder paths should use:
  - [`WorkspaceQueryGuard`](/Users/jandl.david/Developer/backup/apps/api/app/Application/Workspaces/Support/WorkspaceQueryGuard.php) `->applyToQuery($builder, 'workspace_id')`
- Parent-bound relation exception:
  - if the parent model is already the authorized tenant boundary, the child relation may bypass `CurrentWorkspaceScope` explicitly
  - examples: `User::accessibleMemberships()`, `Workspace::currentSubscription()`
- New workspace-owned model checklist:
  - add `workspace_id`
  - use `BelongsToWorkspace`
  - use `forWorkspace()` instead of handwritten `where('workspace_id', ...)` where practical
  - if a parent relation must cross the active workspace context safely, add an explicit `withoutGlobalScope(CurrentWorkspaceScope::class)` with a short comment

## Escape hatches

- Route-level bypass: internal platform endpoints use `workspace.context:bypass,<reason>`.
- Query-level bypass:
  - `Model::withoutGlobalScope(CurrentWorkspaceScope::class)`
  - `WorkspaceScopedModel::runWithoutWorkspaceScopeFor('internal reason', fn () => ...)`
- Use bypass only for internal monitoring, cross-workspace maintenance, or controlled backoffice workflows.

## Controller and policy usage

- Controllers still authorize against the current workspace or resolved resource.
- Global scope is an additional safety net, not a replacement for authorization.
- Shared policy helpers in [`AuthorizesWorkspaceAccess`](/Users/jandl.david/Developer/backup/apps/api/app/Policies/Concerns/AuthorizesWorkspaceAccess.php) keep role checks consistent after the scope change.

## Performance notes

- The scope adds a single indexed `workspace_id` predicate to affected queries.
- Existing relation-based queries continue to work; direct model lookups now fail closed by default.
- Internal routes bypass the scope to avoid double-filtering multi-workspace monitoring queries.
