# Platform-Managed Storage

## Purpose

Platform-managed storage lets eligible workspaces store backup artifacts on platform-operated S3-compatible object storage instead of a customer-owned bucket. It exists alongside customer-managed storage and is designed so future billing or usage-based packaging can attach to the same domain model without changing the backup execution path.

This document is a technical description of the feature. It is not legal advice and does not replace the actual published legal documents.

## Storage modes

| Topic | Customer-managed storage | Platform-managed storage |
| --- | --- | --- |
| Bucket ownership | Workspace-owned | Platform-operated |
| Credentials used by agent | Customer-provided | Runtime credentials injected by control plane |
| Feature gating | Always available if a target exists | Requires plan entitlement, active write-eligible subscription state, runtime configuration, legal acceptance, retention compliance, and quota |
| Quota accounting | Not billed by platform domain model | Counted against workspace managed storage quota |
| Legal acceptance | Not required for storage itself | Required for current managed storage legal package |
| Retention / purge accounting | Artifact metadata only | Artifact metadata plus quota reclamation, purge queue, audit trail |

## Architecture overview

### Main components

- Angular operator console presents the activation flow, quota posture, legal status, and artifact lifecycle.
- Laravel API is the control plane for entitlements, quotas, legal acceptance, artifact metadata, retention, purge orchestration, audit logs, and internal monitoring.
- Go agent still performs the actual backup work near the protected workload.
- The object storage data path remains direct between agent and storage. The backend stores metadata only.
- Scheduler and queue workers perform retention scans and purge execution asynchronously.

### High-level runtime flow

1. An operator selects platform-managed storage in the console.
2. The API verifies plan capability, subscription status, runtime configuration, legal acceptance, retention limit, and quota headroom.
3. The API provisions or reuses the workspace platform-managed target metadata.
4. A backup job is queued with a managed storage reservation.
5. The agent receives runtime storage credentials in the job payload, uploads directly to the platform bucket, and returns artifact metadata.
6. The API registers the artifact, moves reserved capacity into committed usage, and records audit events.
7. Retention expiry later moves the artifact into the purge workflow and reclaims quota.

## Domain model

### Subscription and plan capability layer

- `plans` define entitlements and limits such as:
  - `managed_storage_enabled`
  - `managed_storage_quota_gb`
  - `max_retention_days`
  - `max_agents`
  - `max_database_connections`
  - `max_storage_targets`
  - `max_active_backup_policies`
- `workspace_subscriptions` add lifecycle state:
  - `active`
  - `trialing`
  - `past_due`
  - `canceled`
  - `expired`
- Managed storage write access depends on both plan capability and subscription state.

### Legal and consent layer

- `legal_documents` define stable document codes such as:
  - `managed_storage_terms`
  - `data_processing_notice`
  - `retention_and_deletion_notice`
- `legal_document_versions` store the versioned published body.
- `workspace_legal_acceptances` record which workspace, through which user, accepted which version and when.

### Artifact and accounting layer

- `backup_artifacts` store:
  - `storage_mode`
  - `size_bytes`
  - `retention_expires_at`
  - `purge_scheduled_at`
  - `deleted_at`
  - `purged_at`
- `workspace_storage_usages` hold aggregate counters per workspace and storage mode.
- `storage_usage_events` hold the immutable accounting ledger used for auditability and future billing expansion.

## Feature gating and activation rules

Platform-managed storage is available only when all of the following are true:

1. The current plan exposes `managed_storage_enabled`.
2. The current subscription state allows managed storage writes.
3. The platform-managed storage runtime is configured on the backend.
4. Every required published legal document version for the feature is accepted by the workspace.
5. The requested policy retention does not exceed the plan retention ceiling.
6. Enough quota remains after considering both committed usage and active reservations.

The console surfaces these checks through:

- dashboard plan and quota cards
- managed storage center
- compliance page
- storage mode selectors on backup policy creation

## Subscription and quota enforcement

### Workspace summary payload

The workspace subscription summary returns a managed storage payload that includes:

- plan feature enabled flag
- subscription status and whether writes are allowed
- quota bytes
- used bytes
- reserved bytes
- consumed bytes
- remaining bytes
- usage percentage
- retention limit days
- legal acceptance summary
- degradation posture for inactive subscriptions

### Reservation model

To stay safe under concurrent backup creation, the API reserves managed storage capacity before job dispatch:

1. Job creation locks the workspace and usage row.
2. Estimated artifact size is reserved.
3. The reservation counts toward quota immediately.
4. Artifact registration either consumes the reservation or requires additional quota if the actual size exceeds the estimate.
5. Failed or canceled jobs release the reservation.

This avoids the most common race where multiple backup jobs each observe the same free capacity and all proceed.

## Retention and purge lifecycle

### Retention calculation

- Backup policy retention days are constrained by the plan limit.
- Artifact lifecycle timestamps are derived at registration time from the effective retention.
- `retention_expires_at` and `purge_scheduled_at` mark when the artifact becomes purge-eligible.

### Purge workflow

1. The scheduler finds expired artifacts.
2. Eligible artifacts are moved to `queued`.
3. Queue workers attempt physical object deletion.
4. On success the artifact is soft-deleted, marked purged, and managed storage usage is reclaimed.
5. On failure the artifact enters `failed` with retry scheduling.
6. Stale queued items can be re-queued safely.

Purge is intentionally idempotent. Re-running the job on an already purged artifact is a no-op.

## Legal acceptance flow

The managed storage legal flow is versioned and workspace-scoped:

1. Backend publishes placeholder or real legal documents by stable code.
2. The console lists the current required versions.
3. An operator explicitly checks and confirms the current package.
4. The API records acceptance with workspace, user, version, timestamp, and request metadata.
5. Feature gating re-checks the current published versions, so publishing a new required version re-opens the consent gate.

## Compliance and audit model

Managed storage events are audit-oriented by default. Relevant events include:

- legal document acceptance
- consent completion
- usage reservation created or released
- artifact usage recorded or released
- purge queued
- purge failed
- purge completed
- manual or automatic recalculation

Internal admin/compliance endpoints summarize:

- which workspaces use platform-managed storage
- quota-heavy workspaces
- legal acceptance coverage
- expiring artifacts
- purge queue posture
- audit event breakdowns

## Degradation rules after subscription loss

Platform-managed storage does not silently disappear when a subscription becomes inactive.

### `past_due`, `canceled`, `expired`

- existing platform-managed artifacts remain listed
- restore and retention workflows remain visible
- purge continues to run
- new platform-managed backup jobs are blocked
- new activation or default-mode selection is blocked

This behavior is intentionally read-oriented for existing artifacts and write-blocked for new storage usage.

## Security and privacy

### Data path

- The Laravel API does not proxy backup file bodies.
- The agent uploads directly to object storage.
- The backend keeps metadata, lifecycle state, legal acceptance, and accounting only.

### Secret handling

- Platform-managed storage credentials stay in backend runtime configuration, not in workspace settings.
- Agent payloads receive only the credentials needed for the active job.
- Structured logs redact passwords, secrets, tokens, access keys, and passphrases.

### Legal and audit posture

- Consent is versioned and attributable to a specific workspace and user.
- The UI clearly states that platform-managed storage means data lands on platform infrastructure.
- Retention and deletion behavior is disclosed before activation.

## Relevant docs

- [Plan capability model](/Users/jandl.david/Developer/backup/docs/plan-capability-model.md)
- [Platform-managed storage operations](/Users/jandl.david/Developer/backup/docs/platform-managed-storage-operations.md)
- [Security model](/Users/jandl.david/Developer/backup/docs/security-model.md)
- [Backup flow](/Users/jandl.david/Developer/backup/docs/backup-flow.md)
