# Backup Platform Monorepo

Production-oriented monorepo for a multi-tenant backup SaaS with a Laravel control plane, Angular operator console, and Go outbound agent.

## Stack

- Laravel 11 REST API
- Angular 21 standalone frontend
- Go 1.24 agent
- PostgreSQL 16
- Redis 7
- S3 / MinIO compatible object storage
- Docker Compose for local development

## Repository layout

```text
apps/
  api/
  web/
  agent/
docs/
infra/
docker-compose.yml
Makefile
```

## Quick start

```bash
cp .env.example .env
cp apps/api/.env.example apps/api/.env
cp apps/agent/.env.example apps/agent/.env
cp apps/web/.env.example apps/web/.env
make bootstrap
make up
```

Local endpoints:

- Web UI: [http://localhost:4200](http://localhost:4200)
- API: [http://localhost:8000](http://localhost:8000)
- API readiness: [http://localhost:8000/api/v1/health/ready](http://localhost:8000/api/v1/health/ready)
- Agent liveness: [http://localhost:8081/healthz](http://localhost:8081/healthz)
- MinIO console: [http://localhost:9001](http://localhost:9001)

## Developer workflows

```bash
make lint
make test
make build
make smoke
make docker-build
make prod-config
```

## Production packaging

- API image: [`apps/api/Dockerfile`](/Users/jandl.david/Developer/backup/apps/api/Dockerfile)
- Web image: [`apps/web/Dockerfile`](/Users/jandl.david/Developer/backup/apps/web/Dockerfile)
- Agent image: [`apps/agent/Dockerfile`](/Users/jandl.david/Developer/backup/apps/agent/Dockerfile)
- Production example: [`infra/compose/docker-compose.production.yml`](/Users/jandl.david/Developer/backup/infra/compose/docker-compose.production.yml)
- CI workflow: [`.github/workflows/ci.yml`](/Users/jandl.david/Developer/backup/.github/workflows/ci.yml)

## Highlights

- outbound-only agent model
- SPA auth hardened to cookie-based Sanctum sessions with CSRF protection
- explicit workspace API tokens for CLI, automation, and external integrations
- approval-gated restore workflow
- customer-managed and platform-managed artifact storage modes
- platform-managed storage with legal gating, quota accounting, retention, and purge
- free-plan usage enforcement
- health endpoints, smoke checks, and container healthchecks
- dark-first premium operator UI with glassmorphism design system

## Documentation

- [Architecture](/Users/jandl.david/Developer/backup/docs/architecture.md)
- [Local development](/Users/jandl.david/Developer/backup/docs/local-development.md)
- [Deployment notes](/Users/jandl.david/Developer/backup/docs/deployment-notes.md)
- [Agent install guide](/Users/jandl.david/Developer/backup/docs/agent-install-guide.md)
- [Security model](/Users/jandl.david/Developer/backup/docs/security-model.md)
- [Browser vs machine auth](/Users/jandl.david/Developer/backup/docs/browser-machine-auth.md)
- [Backup flow](/Users/jandl.david/Developer/backup/docs/backup-flow.md)
- [Restore flow](/Users/jandl.david/Developer/backup/docs/restore-flow.md)
- [Platform-managed storage](/Users/jandl.david/Developer/backup/docs/platform-managed-storage.md)
- [Platform-managed storage operations](/Users/jandl.david/Developer/backup/docs/platform-managed-storage-operations.md)
- [Docs index](/Users/jandl.david/Developer/backup/docs/README.md)
