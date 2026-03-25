# Agent Onboarding

## Goal

Provide a first secure onboarding flow for outbound agents without opening inbound ports on the target host.

## Flow

1. A workspace admin or owner generates a one-time registration token from the control plane.
2. The token is passed to the agent during the first startup, together with the control plane URL.
3. The agent generates a local `ed25519` identity, sends the public key and fingerprint to the API, and exchanges the one-time token for a persisted agent credential.
4. The API marks the registration token as used, creates the workspace-scoped agent record, stores the first identity, and writes audit events.
5. The agent stores its state locally with `0700` directory and `0600` file permissions, then starts periodic outbound check-ins.
6. Every check-in updates `last_seen_at`; stale agents resolve to `offline` while explicitly revoked agents stay `revoked`.
7. After onboarding, the agent polls only whitelistelt orchestration jobokat, reports progress, and stores only a local workflow manifest placeholder during this foundation phase.

## Local install example

```bash
cp apps/agent/.env.example apps/agent/.env
```

Set at minimum:

- `AGENT_SERVER_URL`
- `AGENT_REGISTRATION_TOKEN` for the first run only
- `AGENT_NAME` if the hostname is not descriptive enough
- `AGENT_STATE_DIR` for persisted identity and credential storage
- `AGENT_JOB_POLL_INTERVAL` and `AGENT_JOB_POLL_LIMIT` to control outbound orchestration polling cadence

First run:

```bash
cd apps/agent
go run ./cmd/agent
```

After successful registration the agent keeps using the persisted credential in `AGENT_STATE_DIR/state.json`. The original registration token is not needed on subsequent restarts.

## Security notes

- Registration tokens are single-use and expire automatically.
- The API stores only hashed registration tokens and hashed agent credentials.
- The agent persists an `ed25519` private key for future identity evolution, including an mTLS-compatible direction later.
- The agent does not expose or support arbitrary remote shell execution.
- The current flow is intentionally limited to registration and heartbeat; later backup and restore work should stay on explicitly defined workflows.
- The current `backup_database`, `test_connection`, and `verify_backup` handlers are safe foundation workflows without generic shell execution; `restore_database` is reserved and currently returns a controlled failure until the restore pipeline is implemented.
