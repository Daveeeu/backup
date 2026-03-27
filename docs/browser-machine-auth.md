# Browser vs Machine Auth

## Supported auth models

- Browser operator auth:
  - Laravel Sanctum stateful session
  - `httpOnly` session cookie
  - CSRF bootstrap through `/sanctum/csrf-cookie`
  - intended for the Angular operator console only
- Machine / CLI / integration auth:
  - explicit workspace API token
  - bearer token sent in the `Authorization` header
  - intended for CI, scripts, CLIs, and external integrations

## Security boundary

- Browser login and register flows do not return bearer tokens.
- The Angular app does not persist auth tokens in `localStorage` or `sessionStorage`.
- Machine tokens are created only from an authenticated browser session.
- The plain-text machine token secret is shown exactly once when issued.
- Tokens are revokable and carry explicit abilities.

## Workspace API token model

- storage:
  - backed by Laravel Sanctum personal access tokens
  - bound to a single `workspace_id`
  - exposed externally through a stable `public_id`
- abilities:
  - `workspace.read`
  - `workspace.write`
- role gating:
  - viewers can issue read-only tokens
  - operators, admins, and owners can issue write-capable tokens
- audit events:
  - `auth.api_token_created`
  - `auth.api_token_revoked`

## Recommended usage

- Use browser sessions for:
  - daily operator work
  - dashboard access
  - settings and compliance workflows
- Use machine tokens for:
  - CI/CD jobs
  - CLI automation
  - external integrations that cannot use browser cookies

## Operational notes

- Prefer read-only tokens unless a workflow must mutate workspace data.
- Keep token lifetimes short.
- Store created secrets in a real secret manager.
- Revoke tokens when an integration is retired or rotated.
- Keep `API_TOKEN_DEFAULT_EXPIRATION_DAYS` and `API_TOKEN_MAX_EXPIRATION_DAYS` aligned with platform policy.

## Session deployment notes

- Same-site subdomain deployments can usually use:
  - `SESSION_SAME_SITE=lax`
  - `SESSION_DOMAIN=.example.com`
- Cross-site SPA deployments require:
  - `SESSION_SAME_SITE=none`
  - `SESSION_SECURE_COOKIE=true`
  - HTTPS on both origins
  - exact `SANCTUM_STATEFUL_DOMAINS` and `CORS_ALLOWED_ORIGINS`

## API surface

- browser-session-only:
  - `POST /api/v1/auth/logout`
  - `POST /api/v1/auth/session/refresh`
  - `GET|POST|DELETE /api/v1/workspaces/current/api-tokens`
- machine-token-capable:
  - `GET /api/v1/auth/me`
  - workspace-scoped read routes with `workspace.read`
  - workspace-scoped write routes with `workspace.write`

## Things this model intentionally avoids

- no browser bearer-token login contract
- no `localStorage` auth token persistence
- no implicit machine token issuance during sign-in
