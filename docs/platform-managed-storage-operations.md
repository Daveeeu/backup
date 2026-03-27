# Platform-Managed Storage Operations

## Runtime prerequisites

The backend must be configured with platform-managed storage credentials and a bucket or compatible endpoint.

Required runtime inputs:

- `MANAGED_STORAGE_PROVIDER`
- `MANAGED_STORAGE_BUCKET`
- `MANAGED_STORAGE_REGION`
- `MANAGED_STORAGE_ACCESS_KEY_ID`
- `MANAGED_STORAGE_SECRET_ACCESS_KEY`

Optional but commonly used:

- `MANAGED_STORAGE_ENDPOINT`
- `MANAGED_STORAGE_USE_PATH_STYLE_ENDPOINT`
- `MANAGED_STORAGE_PREFIX`
- `BACKUP_ARTIFACT_PURGE_STALE_AFTER_SECONDS`
- `BACKUP_ARTIFACT_PURGE_RETRY_BASE_MINUTES`

## Local development

Local development can point platform-managed storage to the same MinIO instance used for customer-managed testing, while keeping the domain model separate through `storage_mode=platform_managed`.

Recommended local mapping:

- `MANAGED_STORAGE_PROVIDER=minio`
- `MANAGED_STORAGE_ENDPOINT=http://localhost:9000`
- `MANAGED_STORAGE_BUCKET=backup-platform-managed`
- `MANAGED_STORAGE_ACCESS_KEY_ID=minio`
- `MANAGED_STORAGE_SECRET_ACCESS_KEY=minioadmin`
- `MANAGED_STORAGE_USE_PATH_STYLE_ENDPOINT=true`

## Health and observability

### API readiness

`GET /api/v1/health/ready` now includes a `managed_storage` dependency summary with:

- runtime configuration status
- provider
- number of workspace platform-managed targets
- queued purge artifact count
- failed purge artifact count
- stale queued purge artifact count

The managed storage dependency reports:

- `ok` when configured and purge backlog looks healthy
- `warning` when runtime configuration is missing or purge backlog contains stale or failed items
- `error` only if the check itself cannot run

Warnings do not fail the whole API readiness payload by themselves, but they should page operations when this feature is actively sold.

### Internal monitoring console

The internal admin/compliance views are the primary operational dashboard for:

- adoption by workspace and plan
- acceptance coverage
- quota pressure
- expiring artifacts
- purge queue status
- audit event history

## What to monitor

### Capacity posture

- total used bytes
- total reserved bytes
- total deleted bytes
- workspaces above 80% of quota
- workspaces with zero remaining bytes

### Retention and purge posture

- count of expired artifacts
- count of queued purge items
- count of failed purge items
- stale queued purge items
- oldest scheduled purge timestamp

### Subscription and legal posture

- workspaces with plan entitlement but missing legal acceptance
- workspaces in degraded subscription states with remaining managed artifacts
- workspaces that still default to platform-managed storage but lost write eligibility

## Cost control

Platform-managed storage introduces direct infrastructure cost. Suggested controls:

1. Keep quota enforcement strict and reservation-based.
2. Alert when `reserved_bytes` stays elevated for too long, since that usually indicates backup backlog.
3. Alert when `deleted_bytes` grows but purge completion lags, since that often signals reclaim is delayed.
4. Review large workspaces through the usage leaderboard before quota changes.
5. Prefer shorter default retention on lower plans.

## Purge verification checklist

1. Confirm the scheduler is running.
2. Confirm queue workers process the artifact purge queue.
3. Review `purge_failed` and stale queued counts in internal monitoring.
4. Sample-check object deletion directly in the bucket if reclaim is delayed.
5. Run usage recalculation if counters drift after incident recovery.

## Incident recovery

### Object storage unavailable

- new managed storage backups should fail closed
- existing metadata remains available in the API
- purge jobs will retry with backoff
- restore from managed artifacts should remain blocked until storage access is back

### Queue outage

- retention discovery stops progressing
- purge backlog grows
- reserved capacity may remain elevated for queued jobs
- recover by restoring queue workers first, then checking stale reservations and purge backlog

### Subscription or legal publishing mistakes

- feature gating will intentionally block new managed usage
- existing artifacts remain visible and tracked
- fix the subscription state or publish/republish the correct legal version, then re-check the workspace summary and compliance page

### Counter drift

- use the storage accounting recalculation workflow
- compare aggregate artifact state against `workspace_storage_usages`
- keep the usage event ledger for forensic reconstruction

## Recommended runbooks

- Daily: review purge failures and quota warning workspaces
- Weekly: review usage leaderboard and plan alignment
- Before enabling a new paid tier: verify legal versions, quota defaults, and purge queue health in staging
