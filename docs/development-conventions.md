# Development Conventions

## Repository

- Keep all user-facing services inside `apps/`.
- Keep local-only infrastructure assets inside `infra/`.
- Keep architectural and onboarding documentation inside `docs/`.

## Backend

- Expose versioned REST endpoints under `/api/v1`.
- Keep HTTP controllers thin; move orchestration into application services and domain-level actions as the project grows.
- Default to PostgreSQL, Redis, and S3-compatible storage in non-test environments.

## Frontend

- Use Angular standalone components and route-level feature boundaries.
- Prefer signals for local state and derived UI state.
- Keep dashboard surfaces dark-first, glassy, and responsive rather than dense or table-heavy by default.

## Agent

- Keep executable entrypoints in `cmd/`.
- Keep implementation details in `internal/`.
- Keep shared public packages minimal and stable in `pkg/`.

## Environments

- Commit only `.env.example` files.
- Keep local secrets in untracked `.env` files.
- Use service-discovery hostnames from Docker Compose (`postgres`, `redis`, `minio`, `api`) for local container networking.

## Developer commands

- Use the root `Makefile` for common workflows.
- Prefer:
  - `make lint`
  - `make test`
  - `make build`
  - `make smoke`
  - `make docker-build`
  - `make prod-config`
