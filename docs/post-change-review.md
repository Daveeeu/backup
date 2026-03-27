## 1. IMPLEMENTATION STATUS

- item: Secret handling refactor
- status: COMPLETE
- changed files: `apps/api/app/Application/Secrets/Services/JobSecretReferenceService.php`, `apps/api/app/Models/SecretReference.php`, `apps/api/app/Application/Backups/Actions/CreateBackupJobAction.php`, `apps/api/app/Application/Restores/Actions/ApproveRestoreJobAction.php`, `apps/api/app/Http/Controllers/Api/V1/Backups/AgentBackupJobController.php`, `apps/api/database/migrations/2026_03_27_140000_create_secret_references_table.php`, `apps/agent/internal/jobs/jobs.go`, `apps/agent/internal/controlplane/client.go`, `apps/agent/internal/runtime/app.go`
- completed: `backup_jobs.payload` no longer carries plaintext DB or storage credentials for current jobs; secrets are stored in encrypted `secret_references`, resolved just-in-time to the agent, released after completion, and zeroized in agent memory paths.
- missing: no cache-backed ephemeral store exists; backward-compatibility fallback still reads legacy plaintext secrets from old job payloads if such rows still exist.

- item: SSRF hardening
- status: PARTIAL
- changed files: `apps/api/app/Application/Infrastructure/Networking/SafeNetworkTargetValidator.php`, `apps/api/app/Application/Infrastructure/Networking/DnsNetworkAddressResolver.php`, `apps/api/app/Application/DatabaseConnections/Support/DatabaseConnectionTester.php`, `apps/api/app/Application/StorageTargets/Support/StorageTargetConnectionTester.php`, `apps/api/config/network-targets.php`, `apps/api/tests/Unit/Application/Infrastructure/Networking/SafeNetworkTargetValidatorTest.php`, `apps/api/tests/Feature/Api/Settings/WorkspaceResourceSettingsTest.php`
- completed: connection tests block `localhost`, private/reserved IPs, `.internal` domains, invalid endpoint schemes, and support allowlists, short timeouts, and blocked-attempt logging.
- missing: the validator checks DNS before connect, but the actual PDO/S3 clients still reconnect by hostname, so DNS rebinding / TOCTOU is not fully closed.

- item: Hard tenant scoping
- status: PARTIAL
- changed files: `apps/api/app/Application/Workspaces/Support/CurrentWorkspaceContext.php`, `apps/api/app/Http/Middleware/ResolveCurrentWorkspaceContext.php`, `apps/api/app/Models/Concerns/BelongsToWorkspace.php`, `apps/api/app/Models/Scopes/CurrentWorkspaceScope.php`, `apps/api/app/Http/Controllers/Controller.php`, `apps/api/tests/Feature/Api/Workspaces/WorkspaceTenantEnforcementTest.php`
- completed: current-workspace context is request-scoped; many workspace-owned models now get an automatic global `workspace_id` filter; internal routes can bypass explicitly.
- missing: `WorkspaceMember` and `WorkspaceSubscription` still rely on discipline instead of the global scope; raw `DB` queries remain outside the enforcement layer.

- item: Agent credential security
- status: PARTIAL
- changed files: `apps/api/app/Application/Agents/Support/AgentSecretHasher.php`, `apps/api/app/Application/Agents/Actions/AuthenticateAgentIdentityAction.php`, `apps/api/app/Application/Agents/Actions/RotateAgentCredentialAction.php`, `apps/api/app/Application/Agents/Actions/RevokeAgentCredentialAction.php`, `apps/api/app/Application/Agents/Actions/RecordAgentCheckInAction.php`, `apps/api/app/Http/Controllers/Api/V1/AgentCredentialController.php`, `apps/api/app/Models/AgentIdentity.php`, `apps/api/database/migrations/2026_03_27_150000_harden_agent_credentials.php`, `apps/agent/internal/controlplane/client.go`, `apps/agent/internal/runtime/app.go`
- completed: Argon2id-compatible hashing is in place via Laravel hashing, legacy SHA-256 credentials remain valid until rotation, rotation is zero-downtime, superseded credentials get revoked on first successful use of the new credential, and brute-force throttling exists.
- missing: there is no explicit operator/admin credential revoke-management API or UI; channel binding / mTLS is still absent.

- item: Frontend auth hardening
- status: COMPLETE
- changed files: `apps/api/app/Http/Controllers/Api/V1/AuthController.php`, `apps/api/app/Http/Middleware/EnsureStatefulFrontendRequests.php`, `apps/api/config/sanctum.php`, `apps/api/config/cors.php`, `apps/web/src/app/core/auth/auth-session.service.ts`, `apps/web/src/app/core/auth/auth.api.ts`, `apps/web/src/app/core/http/auth-token.interceptor.ts`, `apps/web/src/app/core/http/backend-url.utils.ts`, `apps/web/src/app/app.config.ts`, `apps/api/tests/Feature/Api/Auth/AuthFlowTest.php`
- completed: Angular no longer stores auth tokens in `localStorage`; auth uses `httpOnly` Sanctum session cookies with CSRF bootstrap, `withCredentials`, and session refresh.
- missing: no user-facing “logout all devices” flow; existing non-browser clients that depended on login/register bearer tokens are no longer first-class.

## 2. REGRESSION CHECK

- backend: `/api/v1/auth/login` and `/api/v1/auth/register` no longer return bearer tokens; any external client that depended on the old PAT contract will break.
- frontend: no test/build break found; startup now performs an extra `/sanctum/csrf-cookie` bootstrap request before session restore.
- agent: no build/test regression found; bearer-based agent credential transport remains unchanged.
- migration / compatibility kockázatok: `2026_03_27_140000_create_secret_references_table.php` mutates historical `backup_jobs.payload` rows in place; `2026_03_27_150000_harden_agent_credentials.php` has a lossy rollback path if multiple post-migration identities exist with the same fingerprint.
- auth/session kockázatok: Sanctum session auth is now config-sensitive; wrong `SANCTUM_STATEFUL_DOMAINS`, `CORS_ALLOWED_ORIGINS`, `SESSION_DOMAIN`, or `SESSION_SAME_SITE` values can cause silent auth failure.
- tenancy regressziók: automatic scoping does not cover `WorkspaceMember`, `WorkspaceSubscription`, or raw query paths.
- backup/restore regressziók: backup/restore execution now depends on a second control-plane call for secrets; if `/agents/jobs/{id}/secrets` is unavailable, jobs fail earlier than before.

## 3. SECURITY RE-EVALUATION

### Critical

- none confirmed after this review

### High

- [HIGH] DNS rebinding / TOCTOU remains in connection tests because validation resolves DNS, but `PDO` and `S3Client` later connect with the original hostname. Files: `apps/api/app/Application/Infrastructure/Networking/SafeNetworkTargetValidator.php`, `apps/api/app/Application/DatabaseConnections/Support/DatabaseConnectionTester.php`, `apps/api/app/Application/StorageTargets/Support/StorageTargetConnectionTester.php`
- [HIGH] Tenant enforcement is not universal because `WorkspaceMember` and `WorkspaceSubscription` still lack the global workspace scope. Files: `apps/api/app/Models/WorkspaceMember.php`, `apps/api/app/Models/WorkspaceSubscription.php`

### Medium

- [MEDIUM] Legacy secret fallback still exists and will read plaintext secrets from job payloads if unsanitized legacy rows remain. File: `apps/api/app/Application/Secrets/Services/JobSecretReferenceService.php`
- [MEDIUM] Agent credential revocation exists only as an internal action; there is no explicit operator-facing revoke workflow. Files: `apps/api/app/Application/Agents/Actions/RevokeAgentCredentialAction.php`, `apps/api/app/Http/Controllers/Api/V1/AgentCredentialController.php`
- [MEDIUM] Browser auth is hardened, but machine-client auth backward compatibility is reduced because user login/register PAT issuance was removed. Files: `apps/api/app/Http/Controllers/Api/V1/AuthController.php`, `apps/api/app/Application/Auth/Actions/AuthenticateUserAction.php`

## 4. TEST AND BUILD STATUS

- backend tests: `php artisan test` passed
- frontend build/tests: `npm run lint`, `npm test -- --watch=false`, `npm run build` passed
- agent build/tests: `go test ./...`, `go build ./cmd/agent` passed
- migration status: `php artisan migrate:status --no-ansi` failed in the current local environment with `Migration table not found`
- docker/dev environment status: `docker compose -f docker-compose.yml config -q` passed; warning only: `MINIO_BUCKET_MANAGED_BACKUPS` unset in current local env

## 5. CODE QUALITY IMPACT

- impact: VEGYES
- duplication: LOWER in auth/network validation, still MEDIUM overall
- complexity: HIGHER because session auth, secret references, and tenant context added more moving parts
- maintainability: IMPROVED overall, but config sensitivity and partial coverage on tenant scope/credential management keep it from being clean

## 6. TOP REMAINING ISSUES

1. [HIGH] DNS rebinding TOCTOU remains in resource connection tests because validation and network connect are not IP-pinned
2. [HIGH] `WorkspaceMember` and `WorkspaceSubscription` are still outside the central tenant global scope
3. [MEDIUM] User auth API contract is no longer backward compatible for PAT-based non-browser clients
4. [MEDIUM] Legacy plaintext secret fallback still exists in `JobSecretReferenceService`
5. [MEDIUM] Agent credential revoke/manage flow is internal-only; no explicit operator/admin API exists
6. [MEDIUM] Agent credential migration rollback is lossy if duplicate fingerprints exist after rotation support
7. [MEDIUM] Sanctum session auth has no dedicated readiness/self-check for misconfigured cookie/CORS/stateful-domain settings
8. [MEDIUM] No end-to-end integration test covers real cross-subdomain Sanctum deployment behavior
9. [LOW] Frontend auth bootstrap now always makes an extra CSRF call even for anonymous sessions
10. [LOW] Naming around backup-job secret references is backup-centric even for restore execution jobs, which increases domain confusion

## 7. NEXT BEST 10 TASKS

- title: Pin resource tests to validated IPs
- goal: close DNS rebinding / TOCTOU in DB and storage connection tests
- scope: backend
- priority: high

- title: Extend tenant scope to remaining workspace models
- goal: bring `WorkspaceMember` and `WorkspaceSubscription` under the same central tenant enforcement model
- scope: backend
- priority: high

- title: Add non-browser auth strategy
- goal: restore a supported machine-client auth path without reintroducing browser token storage
- scope: backend/frontend
- priority: high

- title: Remove legacy plaintext secret fallback
- goal: sunset `legacySecretsFromPayload` after a controlled migration window
- scope: backend/agent
- priority: high

- title: Add agent credential revoke management
- goal: expose explicit revoke/list/replace operations for operators or platform admins
- scope: backend/frontend/agent
- priority: medium

- title: Add Sanctum deployment diagnostics
- goal: surface cookie/CORS/stateful-domain misconfiguration through health or debug endpoints
- scope: backend/frontend
- priority: medium

- title: Add cross-domain auth integration tests
- goal: verify SPA session auth across realistic same-site subdomain deployment scenarios
- scope: backend/frontend
- priority: medium

- title: Add migration rollback coverage
- goal: test forward and backward migration safety for `secret_references` and agent credential schema changes
- scope: backend
- priority: medium

- title: Add audit coverage for secret reference expiry and prune
- goal: verify stale unclaimed secrets are pruned and observable
- scope: backend
- priority: medium

- title: Reduce auth bootstrap chatter
- goal: avoid unnecessary CSRF bootstrap requests for clearly anonymous startup states without weakening security
- scope: frontend/backend
- priority: low

## 8. FINAL SUMMARY

- overall score: 7/10
- security score: 7/10
- production readiness score: 7/10
- summary: the five hardening tracks materially improved the platform, but tenant coverage gaps, SSRF TOCTOU, and a few operational/backward-compatibility issues still need follow-up before the security model is considered tight.
