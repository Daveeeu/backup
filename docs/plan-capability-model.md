# Plan capability model

The subscription model stays billing-compatible by separating **plan definition** from **workspace subscription state**.

## Seeded plans

The application seeds these baseline plans from [`apps/api/config/subscriptions.php`](/Users/jandl.david/Developer/backup/apps/api/config/subscriptions.php):

- `free`
- `pro`
- `business`

Each plan stores future-billing-friendly commercial metadata (`code`, `name`, `price_monthly_amount`, `currency`) plus two capability maps:

- `features`: boolean entitlements such as `managed_storage_enabled`
- `limits`: numeric quotas such as `managed_storage_quota_gb` and retention ceilings

## Capability structure

Current managed-storage-related capability keys:

- Features
  - `managed_storage_enabled`
  - `priority_support_placeholder`
- Limits
  - `max_agents`
  - `max_db_connections`
  - `max_storage_targets`
  - `max_active_backup_policies`
  - `max_retention_days`
  - `managed_storage_quota_gb`

Runtime enforcement normalizes these keys into the internal enum-backed model, so older aliases such as `max_database_connections` can still be read without breaking persisted data.

## Subscription state and managed storage

Workspace subscriptions are separate from plan capabilities and can be:

- `active`
- `trialing`
- `past_due`
- `canceled`
- `expired`

Managed storage requires both:

1. A plan that enables `managed_storage_enabled`
2. A subscription state that allows writes (`active` or `trialing`)

`past_due`, `canceled`, and `expired` workspaces enter a degraded managed-storage mode:

- existing platform-managed artifacts remain tracked
- retention and purge rules still apply
- restores can continue to rely on already stored artifacts
- new platform-managed backups and activation actions are blocked

This split lets the platform stay ready for future billing providers without coupling low-level storage enforcement directly to a specific payment integration.
