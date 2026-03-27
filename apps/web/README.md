# Web

Angular 21 standalone operator console for workspace onboarding, backup operations, artifact inventory, restore approvals, and usage visibility.

## UI direction

- dark-first premium SaaS console
- blur-heavy glass panels and soft shadows
- responsive dashboard shell
- skeleton loading states for primary operator surfaces
- runtime-config driven deployment target switching

## Commands

```bash
npm ci
npm run lint
npm run test:ci
npm run build:prod
```

## Docker

- Production image: [`Dockerfile`](/Users/jandl.david/Developer/backup/apps/web/Dockerfile)
- nginx config: [`docker/default.conf`](/Users/jandl.david/Developer/backup/apps/web/docker/default.conf)
- runtime config injection: [`docker/40-runtime-config.sh`](/Users/jandl.david/Developer/backup/apps/web/docker/40-runtime-config.sh)

## Health

- `/healthz` in the production nginx container

## Runtime config

`public/runtime-config.js` remains the deployment seam for `appName`, `apiBaseUrl`, and `agentRelayUrl`.

## Auth mode

The console uses cookie-based Sanctum sessions:

- no browser token persistence in `localStorage`
- backend session cookie stays `httpOnly`
- mutating requests rely on the `XSRF-TOKEN` cookie + `X-XSRF-TOKEN` header

Machine clients should not reuse the browser session. Use the in-app API token management screen at
`/app/api-tokens` to create explicit workspace-bound bearer tokens for CLI or integration use cases.

If `apiBaseUrl` points to a different site, the API must be configured with matching `SANCTUM_STATEFUL_DOMAINS`, `CORS_ALLOWED_ORIGINS`, and secure cookie settings.
