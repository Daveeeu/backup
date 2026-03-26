# Agent

Go-based outbound agent for running near protected workloads on Linux hosts or inside Docker environments.

## Current foundation

- Conventional `cmd/`, `internal/`, and `pkg/` layout
- Environment-driven configuration loader
- One-time registration token onboarding
- Generated `ed25519` identity with locally persisted credential state
- Outbound heartbeat / check-in flow to the Laravel control plane
- Poll-based job orchestration with whitelisted workflow handling
- PostgreSQL and MySQL logical backup execution adapters
- Approval-gated PostgreSQL and MySQL restore execution into fresh target databases
- Gzip compression, checksum calculation, encryption, direct S3 / MinIO transfer, and cleanup
- JSON structured logging and secure local state directory bootstrap

## Useful commands

```bash
go mod tidy
go run ./cmd/agent
go test ./...
go build ./cmd/agent
```

## Environment

Copy `.env.example` to `.env` for local runs and set:

- `AGENT_SERVER_URL` to the control plane
- `AGENT_REGISTRATION_TOKEN` for the first run
- `AGENT_STATE_DIR` for persisted agent identity and credential storage
- `AGENT_NAME` to override the host-derived display name
- `AGENT_LABELS` for host metadata
- `AGENT_JOB_POLL_INTERVAL` and `AGENT_JOB_POLL_LIMIT` for outbound orchestration cadence
- `AGENT_BACKUP_CONNECT_TIMEOUT`, `AGENT_BACKUP_DUMP_TIMEOUT`, `AGENT_BACKUP_PROCESS_TIMEOUT`, and `AGENT_BACKUP_UPLOAD_TIMEOUT` for backup pipeline bounds
- `AGENT_RESTORE_CONNECT_TIMEOUT`, `AGENT_RESTORE_DOWNLOAD_TIMEOUT`, `AGENT_RESTORE_PROCESS_TIMEOUT`, and `AGENT_RESTORE_EXEC_TIMEOUT` for restore pipeline bounds
- `AGENT_PG_DUMP_BINARY`, `AGENT_MYSQLDUMP_BINARY`, `AGENT_PSQL_BINARY`, and `AGENT_MYSQL_BINARY` for system tool overrides
- `AGENT_ENCRYPTION_PASSPHRASE` when backup policy encryption is enabled

## System dependencies

The agent executes native database tooling directly and must have these binaries available in `PATH`:

- `pg_dump` for PostgreSQL backups
- `mysqldump` for MySQL backups
- `psql` for PostgreSQL restores
- `mysql` for MySQL restores

See [Agent runtime dependencies](/Users/jandl.david/Developer/backup/docs/agent-runtime-dependencies.md) for installation notes and the local Docker image setup.

## Registration flow

1. Generate a workspace-scoped registration token from the API.
2. Start the agent with `AGENT_SERVER_URL` and `AGENT_REGISTRATION_TOKEN`.
3. The agent generates an `ed25519` identity, registers once, stores its credential in `state.json`, and then starts check-ins.
4. The agent keeps polling for whitelisted orchestration jobs and reports structured progress updates for both backups and approval-gated restores.
5. Remove the registration token from the runtime environment after the first successful boot.

The agent is outbound-only and does not support arbitrary remote shell execution.
