# Agent

Go-based outbound agent for running near protected workloads on Linux hosts or inside Docker environments.

## Current foundation

- Conventional `cmd/`, `internal/`, and `pkg/` layout
- Environment-driven configuration loader
- One-time registration token onboarding
- Generated `ed25519` identity with locally persisted credential state
- Outbound heartbeat / check-in flow to the Laravel control plane
- Poll-based job orchestration with whitelistelt workflow handling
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

## Registration flow

1. Generate a workspace-scoped registration token from the API.
2. Start the agent with `AGENT_SERVER_URL` and `AGENT_REGISTRATION_TOKEN`.
3. The agent generates an `ed25519` identity, registers once, stores its credential in `state.json`, and then starts check-ins.
4. The agent keeps polling for whitelistelt orchestration jobs and reports structured progress updates.
5. Remove the registration token from the runtime environment after the first successful boot.

The agent is outbound-only and does not support arbitrary remote shell execution.
