# Documentation Index

## Core guides

- [Architecture](/Users/jandl.david/Developer/backup/docs/architecture.md): monorepo shape, runtime topology, and domain boundaries
- [Local development](/Users/jandl.david/Developer/backup/docs/local-development.md): bootstrap, local stack, and managed storage dev setup
- [Deployment notes](/Users/jandl.david/Developer/backup/docs/deployment-notes.md): production packaging, managed storage runtime requirements, and health checks
- [Security model](/Users/jandl.david/Developer/backup/docs/security-model.md): trust boundaries, secret handling, restore safety, and managed storage privacy controls
- [Browser vs machine auth](/Users/jandl.david/Developer/backup/docs/browser-machine-auth.md): Sanctum browser sessions, workspace API tokens, and recommended client usage

## Workflow guides

- [Backup flow](/Users/jandl.david/Developer/backup/docs/backup-flow.md): backup job lifecycle and artifact metadata path
- [Restore flow](/Users/jandl.david/Developer/backup/docs/restore-flow.md): approval-gated restore lifecycle
- [Agent install guide](/Users/jandl.david/Developer/backup/docs/agent-install-guide.md): outbound agent install and runtime prerequisites
- [Agent runtime dependencies](/Users/jandl.david/Developer/backup/docs/agent-runtime-dependencies.md): `pg_dump`, `mysqldump`, `psql`, and `mysql`
- [Agent credential incident response](/Users/jandl.david/Developer/backup/docs/agent-credential-incident-response.md): rotate, revoke, cutover, and reconnect recovery guidance

## Subscription and managed storage

- [Plan capability model](/Users/jandl.david/Developer/backup/docs/plan-capability-model.md): seeded plans, capabilities, and subscription state semantics
- [Platform-managed storage](/Users/jandl.david/Developer/backup/docs/platform-managed-storage.md): architecture, feature gating, quota enforcement, legal acceptance, compliance, and degradation rules
- [Platform-managed storage operations](/Users/jandl.david/Developer/backup/docs/platform-managed-storage-operations.md): monitoring, purge verification, cost control, and incident recovery guidance

## Platform safety rails

- [Tenant enforcement](/Users/jandl.david/Developer/backup/docs/tenant-enforcement.md): request-scoped workspace context, model isolation, and internal bypass rules
- [Resource connection DNS pinning](/Users/jandl.david/Developer/backup/docs/resource-connection-dns-pinning.md): validated target flow, PDO/S3 pinning, and TOCTOU guardrails
- [Job secret fallback retirement](/Users/jandl.david/Developer/backup/docs/job-secret-fallback-retirement.md): legacy plaintext payload audit, sanitization, and disablement checklist
