# Deployment Notes

## Production example

Use the example stack in [`infra/compose/docker-compose.production.yml`](/Users/jandl.david/Developer/backup/infra/compose/docker-compose.production.yml).

1. Copy the env template:

```bash
cp infra/compose/.env.production.example infra/compose/.env.production
```

2. Replace all placeholder secrets:

- `APP_KEY`
- `POSTGRES_PASSWORD`
- `MINIO_ROOT_PASSWORD`
- `AWS_SECRET_ACCESS_KEY`
- `AGENT_REGISTRATION_TOKEN`
- `AGENT_ENCRYPTION_PASSPHRASE`
- `MANAGED_STORAGE_ACCESS_KEY_ID`
- `MANAGED_STORAGE_SECRET_ACCESS_KEY`

3. Validate the stack:

```bash
docker compose --env-file infra/compose/.env.production -f infra/compose/docker-compose.production.yml config
```

4. Start the platform:

```bash
docker compose --env-file infra/compose/.env.production -f infra/compose/docker-compose.production.yml up -d --build
```

The production example seeds the canonical plans and legal documents on API
boot so first-run workspace creation works without manual seeding.

## Included services

- `edge`: nginx reverse proxy for same-origin web and API access
- `web`: Angular static bundle served by nginx
- `api`: Laravel HTTP runtime with migrations and seeders on boot for the example stack
- `queue`: Laravel queue worker
- `scheduler`: Laravel scheduler worker
- `postgres`
- `redis`
- `minio`
- `agent` under the optional `agent` profile

## Recommended production adjustments

- Move PostgreSQL, Redis, and object storage to managed services.
- Terminate TLS in front of `edge` or replace it with your ingress controller.
- Set `APP_URL` and `CORS_ALLOWED_ORIGINS` to the real operator-console origin.
- Configure Sanctum stateful session auth explicitly:
  - `SANCTUM_STATEFUL_DOMAINS=app.example.com,api.example.com`
  - `CORS_SUPPORTS_CREDENTIALS=true`
  - `SESSION_HTTP_ONLY=true`
  - `SESSION_SECURE_COOKIE=true`
  - `SESSION_SAME_SITE=lax` for same-site subdomains, or `none` only when the frontend and API are on different sites behind HTTPS
  - `SESSION_DOMAIN=.example.com` when sharing cookies across subdomains
- Keep same-origin session routes wired through the edge proxy:
  - proxy `/sanctum/` to the Laravel API
  - proxy `/api/` to the Laravel API
  - proxy `/` to the Angular web container
- Configure machine-token policy explicitly:
  - `API_TOKEN_DEFAULT_EXPIRATION_DAYS`
  - `API_TOKEN_MAX_EXPIRATION_DAYS`
  - prefer short default expirations for production
- Keep the agent profile disabled until a valid registration token is provisioned.
- Rotate storage and agent credentials regularly.
- Treat browser sessions and machine tokens as separate auth surfaces:
  - browser auth stays cookie-based
  - automation auth uses workspace API tokens created intentionally from settings
- Run database backups for PostgreSQL separately from platform-level customer backups.
- Treat platform-managed storage as its own runtime:
  - keep backend runtime credentials separate from customer credentials
  - ensure the scheduler and queue workers run continuously for retention and purge
  - monitor `/api/v1/health/ready` for managed storage warnings
  - verify object lifecycle costs against workspace quota assumptions

## Health checks

- `edge`: `/healthz`
- `web`: `/healthz`
- `api`: `/api/v1/health/ready`
- `agent`: `/readyz`

The API readiness payload includes a `managed_storage` dependency summary for configuration and purge backlog posture.

## CI alignment

The production example is validated in CI through:

- image builds for all three app Dockerfiles
- compose rendering through `make prod-config`
