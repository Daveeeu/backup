# Backup Platform Monorepo

Monorepo foundation for a multi-tenant SaaS backup platform with a Laravel 11 control plane, an Angular 21 web console, and a Go-based outbound agent for Linux hosts or Docker workloads.

## Structure

```text
.
|-- apps
|   |-- agent
|   |-- api
|   `-- web
|-- docs
|-- infra
|-- docker-compose.yml
`-- Makefile
```

## Stack

- Backend: Laravel 11 REST API
- Frontend: Angular 21 standalone app shell
- Agent: Go 1.24
- Database: PostgreSQL 16
- Queue/Cache: Redis 7
- Object storage: S3 / MinIO compatible
- Local development: Docker Compose

## Quick Start

1. Copy the environment files:

   ```bash
   cp .env.example .env
   cp apps/api/.env.example apps/api/.env
   cp apps/agent/.env.example apps/agent/.env
   ```

2. Start the local development stack:

   ```bash
   make up
   ```

3. Open the applications:

- Web UI: [http://localhost:4200](http://localhost:4200)
- API: [http://localhost:8000](http://localhost:8000)
- API health: [http://localhost:8000/api/v1/health](http://localhost:8000/api/v1/health)
- MinIO console: [http://localhost:9001](http://localhost:9001)

## Local Commands

```bash
make bootstrap
make test
make build
make down
```

## Notes

- The agent foundation is outbound-first. It is prepared for a future control-plane channel over WebSocket, SSE, or gRPC without requiring inbound ports on customer infrastructure.
- The API is configured for PostgreSQL, Redis, queue workers, S3-compatible storage, and approval-gated restore workflows via environment variables.
- The web app ships with a dark-first dashboard shell and runtime config placeholder via `public/runtime-config.js`.

## Documentation

- [Architecture](docs/architecture.md)
- [Agent onboarding](docs/agent-onboarding.md)
- [Agent runtime dependencies](docs/agent-runtime-dependencies.md)
- [Development conventions](docs/development-conventions.md)
- [Docs index](docs/README.md)
