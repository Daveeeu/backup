# Local Development Setup

## Prerequisites

- Docker and Docker Compose
- PHP 8.2+ with Composer if running the API outside containers
- Node.js 24 and npm if running the web app outside containers
- Go 1.24 if running the agent outside containers

## First-time bootstrap

```bash
cp .env.example .env
cp apps/api/.env.example apps/api/.env
cp apps/agent/.env.example apps/agent/.env
cp apps/web/.env.example apps/web/.env
make bootstrap
```

## Start the local stack

```bash
make up
```

Services:

- Web: `http://localhost:4200`
- API: `http://localhost:8000`
- API health: `http://localhost:8000/api/v1/health`
- Agent health: `http://localhost:8081/healthz`
- MinIO console: `http://localhost:9001`

## Common commands

```bash
make ps
make logs
make test
make lint
make build
make smoke
make down
```

## App-local commands

### API

```bash
cd apps/api
composer install
composer lint
composer test
```

### Web

```bash
cd apps/web
npm ci
npm run lint
npm run test:ci
npm run build:prod
```

### Agent

```bash
cd apps/agent
go vet ./...
go test ./...
go build ./cmd/agent
```

## Local compose notes

- PostgreSQL, Redis, and MinIO are started automatically.
- The local agent exposes its health server on `${AGENT_HEALTH_PORT}`.
- The local API uses direct Laravel serve mode, while production uses the dedicated app Dockerfiles.
- The web console still reads runtime config from `public/runtime-config.js` in local development.
