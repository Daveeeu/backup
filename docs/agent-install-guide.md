# Agent Install Guide

## Purpose

The agent executes backup and restore work near the target database while keeping the customer environment closed to inbound public traffic.

## Runtime requirements

- Linux host or container runtime
- outbound network access to the control plane and object storage
- `pg_dump` and `psql` for PostgreSQL targets
- `mysqldump` and `mysql` for MySQL targets

See [`docs/agent-runtime-dependencies.md`](/Users/jandl.david/Developer/backup/docs/agent-runtime-dependencies.md) for package-install examples.

## Configuration

Copy the template:

```bash
cp apps/agent/.env.example apps/agent/.env
```

Set at minimum:

- `AGENT_SERVER_URL`
- `AGENT_REGISTRATION_TOKEN` for the first run only
- `AGENT_NAME`
- `AGENT_STATE_DIR`
- `AGENT_BUFFER_DIR`
- `AGENT_HEALTH_ADDRESS`

Recommended:

- `AGENT_ENCRYPTION_PASSPHRASE`
- `AGENT_BACKUP_*` timeout values
- `AGENT_RESTORE_*` timeout values
- `AGENT_LABELS`

## First boot

```bash
cd apps/agent
go run ./cmd/agent
```

On first startup the agent:

1. creates local buffer and state directories with restrictive permissions
2. generates an `ed25519` identity
3. exchanges the registration token for a persisted credential
4. stores state in `state.json`
5. starts check-in and job polling

## Health endpoints

- `/healthz`: process liveness
- `/readyz`: registration and check-in readiness

Example:

```bash
curl http://127.0.0.1:8081/healthz
curl http://127.0.0.1:8081/readyz
```

## Containerized install

Build the production image:

```bash
docker build -f apps/agent/Dockerfile -t backup-agent:local .
```

Run it:

```bash
docker run --rm \
  -e AGENT_SERVER_URL=http://control-plane.internal \
  -e AGENT_REGISTRATION_TOKEN=agtreg_xxx \
  -e AGENT_HEALTH_ADDRESS=0.0.0.0:8081 \
  -p 8081:8081 \
  backup-agent:local
```

## Security notes

- The agent never exposes remote shell execution.
- Sensitive fields are redacted from structured logs.
- Credentials are stored and staged with restrictive filesystem permissions.
- Backup artifacts are uploaded directly to user-owned storage.
- Restore execution is designed for approved fresh-database targets first.

## Credential rotation and incident response

- Operators can manage agent credentials from `/app/agents`.
- Replacement credentials are revealed once and should be copied into the agent state securely.
- The agent can reload an updated on-disk credential after a revoke or supersede event without a full process restart.
- For the full containment and recovery flow, see [Agent credential incident response](/Users/jandl.david/Developer/backup/docs/agent-credential-incident-response.md).
