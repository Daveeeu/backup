# API

Laravel 11 REST control plane for tenant management, backup orchestration, restore workflows, auditability, and agent coordination.

## Current foundation

- Versioned API routes under `/api/v1`
- Health and metadata endpoints
- Multi-tenant auth, workspaces, and workspace-scoped agent onboarding
- PostgreSQL, Redis, and S3-compatible storage env defaults
- Queue-ready Laravel configuration
- Extension points for `Domain`, `Application`, and `Infrastructure`

## Useful commands

```bash
composer install
php artisan serve --host=0.0.0.0 --port=8000
php artisan test
```

## Environment

Copy `.env.example` to `.env` and adjust:

- PostgreSQL connection
- Redis connection
- S3 / MinIO credentials and endpoint
- Allowed CORS origins for the Angular console
- Agent registration token TTL and offline detection thresholds
