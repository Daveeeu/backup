# Agent

Go-based outbound agent for running near protected workloads on Linux hosts or inside Docker environments.

## Current foundation

- Conventional `cmd/`, `internal/`, and `pkg/` layout
- Environment-driven configuration loader
- One-time registration token onboarding
- Generated `ed25519` identity with locally persisted credential state
- Reload-on-reject credential recovery when the local state file has been updated
- Outbound heartbeat and job polling
- PostgreSQL and MySQL logical backup execution adapters
- Approval-gated PostgreSQL and MySQL restore execution into fresh target databases
- Gzip compression, checksum calculation, encryption, direct S3 / MinIO transfer, and cleanup
- JSON structured logging with secret redaction
- Local liveness and readiness endpoints

## Commands

```bash
go mod tidy
go run ./cmd/agent
go test ./...
go build ./cmd/agent
```

## Environment

Copy `.env.example` to `.env` for local runs and set:

- `AGENT_SERVER_URL`
- `AGENT_REGISTRATION_TOKEN`
- `AGENT_STATE_DIR`
- `AGENT_BUFFER_DIR`
- `AGENT_NAME`
- `AGENT_LABELS`
- `AGENT_HEALTH_ADDRESS`
- `AGENT_ENCRYPTION_PASSPHRASE`

## Docker

- Production image: [`Dockerfile`](/Users/jandl.david/Developer/backup/apps/agent/Dockerfile)

## Health

- `/healthz`
- `/readyz`

## System dependencies

See [Agent runtime dependencies](/Users/jandl.david/Developer/backup/docs/agent-runtime-dependencies.md).

## Credential operations

- Operators can list, rotate, and revoke credentials from the Angular console under `/app/agents`.
- The agent state file remains the local handoff point for replacement credentials.
- See [Agent credential incident response](/Users/jandl.david/Developer/backup/docs/agent-credential-incident-response.md) for cutover and compromise handling.
