# API

Laravel 11 control plane for tenancy, auth, backup policies, artifacts, restore approvals, usage enforcement, and audit logging.

## Notable runtime features

- versioned REST API under `/api/v1`
- Sanctum stateful SPA auth with httpOnly session cookies and CSRF protection
- liveness and readiness endpoints
- rate-limited auth, agent, workspace read, and workspace write routes
- security headers middleware and sensitive-input redaction
- plan-aware workspace limit enforcement
- structured artifact metadata persistence without file streaming

## Commands

```bash
composer install
composer lint
composer test
php artisan serve --host=0.0.0.0 --port=8000
```

## Docker

- Production image: [`Dockerfile`](/Users/jandl.david/Developer/backup/apps/api/Dockerfile)
- nginx config: [`docker/nginx.conf`](/Users/jandl.david/Developer/backup/apps/api/docker/nginx.conf)
- supervisor config: [`docker/supervisord.conf`](/Users/jandl.david/Developer/backup/apps/api/docker/supervisord.conf)
- Runtime PHP settings: [`docker/php.ini`](/Users/jandl.david/Developer/backup/apps/api/docker/php.ini)

## Health

- `/api/v1/health`
- `/api/v1/health/live`
- `/api/v1/health/ready`

## SPA auth config

For the Angular console, keep these backend settings aligned:

- `CORS_ALLOWED_ORIGINS`
- `CORS_SUPPORTS_CREDENTIALS=true`
- `SANCTUM_STATEFUL_DOMAINS`
- `SESSION_DOMAIN`
- `SESSION_SECURE_COOKIE`
- `SESSION_SAME_SITE`

## Machine API tokens

Non-browser clients use explicit workspace API tokens instead of browser session cookies.

- issue, list, and revoke them from `GET|POST|DELETE /api/v1/workspaces/current/api-tokens`
- token secrets are returned only once at creation time
- tokens are workspace-bound, scoped, revokable, and audited
- keep browser sign-in on Sanctum session cookies; do not reuse machine tokens in the Angular app

Relevant settings:

- `API_TOKEN_DEFAULT_EXPIRATION_DAYS`
- `API_TOKEN_MAX_EXPIRATION_DAYS`
