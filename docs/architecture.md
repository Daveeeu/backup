# Architecture Overview

## Platform shape

The repository is a monorepo for a multi-tenant backup SaaS that keeps execution near the protected workload while centralizing orchestration, auditability, and operator UX.

- `apps/api`: Laravel 11 control plane for auth, tenancy, policies, backup jobs, restore approvals, artifacts, usage enforcement, and audit logs
- `apps/web`: Angular 21 standalone operator console for workspace onboarding, backup operations, artifact inventory, restore approvals, and usage visibility
- `apps/agent`: Go outbound agent that registers once, polls the control plane, and performs database backup or restore work locally
- `infra`: local development containers, production compose example, and nginx/minio bootstrap assets
- `docs`: operational, security, install, and flow documentation

## Runtime topology

```text
Operator Browser
  -> Angular web console
  -> Laravel API
      -> PostgreSQL
      -> Redis
      -> S3 / MinIO metadata references

Protected workload host / Docker runtime
  -> Go agent
      -> pg_dump / mysqldump / psql / mysql
      -> S3 / MinIO object storage
      -> Laravel API via outbound HTTPS only
```

## Core design decisions

- Outbound-only agent connectivity: target hosts do not need public inbound ports.
- Control plane stores metadata, not backup file payloads.
- Restore is approval-gated and defaulted toward fresh database targets.
- Workspace membership, plan limits, and audit logging are enforced in the API.
- Storage supports both workspace-owned buckets and platform-managed object storage.

## Main domains

### Identity and tenancy

- Browser operators authenticate through Laravel Sanctum stateful sessions.
- Non-browser clients authenticate through explicit workspace-bound API tokens.
- Workspace membership selects tenant context.
- Roles differentiate viewer, operator, admin, and owner capabilities.

### Agents

- Agents onboard through a one-time registration token.
- The agent generates and stores an `ed25519` identity locally.
- Persisted credentials live in a `0600` state file under a `0700` directory.
- Runtime health is exposed on `/healthz` and `/readyz`.

### Backup orchestration

- Backup policies bind an agent, a database connection, and a storage target.
- Jobs are queued in the API and polled by the agent.
- The agent executes:
  - connect/test
  - dump
  - compress
  - encrypt
  - checksum
  - upload
  - cleanup

### Restore orchestration

- Restore jobs start from existing backup artifacts.
- Operator requests are stored as `requested`.
- Admin or owner approval is required before the agent receives execution work.
- The first restore implementation targets fresh databases by default.

### Plans and usage

- The current plan model is capability-based and seeded with `free`, `pro`, and `business`.
- Limits are enforced server-side for:
  - agents per workspace
  - database connections
  - storage targets
  - active backup policies
  - retention ceiling
- Managed storage adds:
  - plan feature gating
  - subscription state gating
  - legal acceptance gating
  - quota reservation and accounting
  - retention and purge accounting

### Platform-managed storage

- The backend can provision a workspace-scoped platform-managed target backed by platform runtime credentials.
- Backup artifacts still move directly between agent and object storage.
- Managed storage is controlled by:
  - plan capabilities
  - subscription status
  - legal document acceptance
  - quota availability
  - retention policy limits
- Existing managed artifacts degrade to read-oriented visibility when subscription state no longer allows writes.
- Internal admin/compliance endpoints summarize usage, legal posture, retention risk, and purge backlog.

## Health and operability

- API:
  - `/api/v1/health`
  - `/api/v1/health/live`
  - `/api/v1/health/ready`
- Agent:
  - `/healthz`
  - `/readyz`
- Web:
  - `/healthz` in the production nginx container
- Structured smoke checks live in [`scripts/smoke-test.sh`](/Users/jandl.david/Developer/backup/scripts/smoke-test.sh)
- Managed storage readiness contributes an operational summary to `/api/v1/health/ready`.

## Related documentation

- [Platform-managed storage](/Users/jandl.david/Developer/backup/docs/platform-managed-storage.md)
- [Platform-managed storage operations](/Users/jandl.david/Developer/backup/docs/platform-managed-storage-operations.md)
- [Plan capability model](/Users/jandl.david/Developer/backup/docs/plan-capability-model.md)

## Production packaging

- App images:
  - [`apps/api/Dockerfile`](/Users/jandl.david/Developer/backup/apps/api/Dockerfile)
  - [`apps/web/Dockerfile`](/Users/jandl.david/Developer/backup/apps/web/Dockerfile)
  - [`apps/agent/Dockerfile`](/Users/jandl.david/Developer/backup/apps/agent/Dockerfile)
- Production example:
  - [`infra/compose/docker-compose.production.yml`](/Users/jandl.david/Developer/backup/infra/compose/docker-compose.production.yml)
- CI:
  - [`.github/workflows/ci.yml`](/Users/jandl.david/Developer/backup/.github/workflows/ci.yml)
