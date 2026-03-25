# Architecture

## High-level topology

- `apps/api`: Laravel control plane responsible for tenants, auth, policies, backup jobs, restore workflows, audit trails, and integrations.
- `apps/web`: Angular operator console for dashboarding, job orchestration, restore approvals, and tenant-scoped operational workflows.
- `apps/agent`: Go agent running on Linux hosts or inside Docker environments. It connects outbound to the control plane and executes backup or restore work locally.
- `infra`: Local development container assets and MinIO bootstrap scripts.

## Target control flow

1. A tenant admin triggers a backup or restore from the web console.
2. The API persists the request, authorizes the tenant context, and enqueues execution.
3. The agent maintains an outbound control-plane session and pulls signed work from the platform.
4. The agent executes database tooling locally, streams status back to the control plane, and uploads artifacts to an S3-compatible bucket.
5. The API exposes job state, audit events, and storage metadata back to the UI.

## Multi-tenancy direction

- Tenant isolation belongs in the API layer first.
- API endpoints should stay versioned under `/api/v1`.
- Queue jobs, storage keys, and agent registrations should all carry a tenant-scoped identifier.
- Object storage paths should follow a deterministic convention such as `tenants/{tenantId}/backups/{jobId}`.

## Agent connectivity direction

- No inbound ports are required on managed targets.
- The agent should authenticate with a short-lived token or client certificate and establish an outbound control-plane session.
- Backup execution remains local to the target environment; only metadata and artifacts move to the platform.

## Recommended next steps

- Add tenant-aware authentication and RBAC.
- Introduce a persistent agent session protocol.
- Model backup sources, schedules, policies, and retention rules.
- Add asynchronous job orchestration and observability around workers and storage.
