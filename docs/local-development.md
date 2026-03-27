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

## SPA session auth

The operator console now uses Laravel Sanctum with cookie-based sessions instead of bearer tokens in browser storage.

Local defaults:

- `SESSION_SECURE_COOKIE=false`
- `SESSION_SAME_SITE=lax`
- `CORS_SUPPORTS_CREDENTIALS=true`
- `SANCTUM_STATEFUL_DOMAINS=localhost:4200,127.0.0.1:4200,localhost:8000,127.0.0.1:8000`

This works for the standard local setup because `localhost:4200` and `localhost:8000` are different origins but still the same site.

If you move the frontend and API onto different sites in development:

- set `SESSION_SAME_SITE=none`
- set `SESSION_SECURE_COOKIE=true`
- serve both origins over HTTPS
- keep `CORS_ALLOWED_ORIGINS` and `SANCTUM_STATEFUL_DOMAINS` aligned with the exact frontend origin

## Machine API token auth

Non-browser clients should use workspace API tokens instead of trying to reuse browser cookies.

Local defaults:

- `API_TOKEN_DEFAULT_EXPIRATION_DAYS=30`
- `API_TOKEN_MAX_EXPIRATION_DAYS=90`

Recommended local workflow:

1. Sign in through the Angular console.
2. Open `/app/api-tokens`.
3. Create a workspace token with the minimum required scope.
4. Store the revealed token in a local secret store or `.envrc`, not in frontend runtime config.

## Local managed storage setup

The platform-managed storage domain can be exercised locally by pointing it to the same local MinIO instance while keeping a separate bucket or prefix.

Suggested API env values:

```bash
MANAGED_STORAGE_PROVIDER=minio
MANAGED_STORAGE_BUCKET=backup-platform-managed
MANAGED_STORAGE_REGION=eu-central-1
MANAGED_STORAGE_ENDPOINT=http://localhost:9000
MANAGED_STORAGE_ACCESS_KEY_ID=minio
MANAGED_STORAGE_SECRET_ACCESS_KEY=minioadmin
MANAGED_STORAGE_USE_PATH_STYLE_ENDPOINT=true
MANAGED_STORAGE_PREFIX=managed-backups
```

Keep in mind:

- this still represents platform-managed storage only at the domain and credential boundary, not a physically separate local storage cluster
- the Laravel scheduler and queue worker must be running if you want to test retention expiry and purge end to end
- `/api/v1/health/ready` exposes a managed storage dependency summary that is useful when validating the local runtime
