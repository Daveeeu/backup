# Agent

Go-based outbound agent foundation for running near protected workloads on Linux hosts or inside Docker environments.

## Current foundation

- Conventional `cmd/`, `internal/`, and `pkg/` layout
- Environment-driven configuration loader
- Outbound control-plane heartbeat placeholder
- Buffer directory bootstrap for future local snapshot staging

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
- `AGENT_TENANT_SLUG` for local tenant scoping
- `AGENT_LABELS` for host metadata
