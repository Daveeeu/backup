FROM golang:1.24.1-alpine3.21 AS build

WORKDIR /src

COPY apps/agent/go.mod apps/agent/go.sum ./
RUN go mod download

COPY apps/agent ./
RUN CGO_ENABLED=0 GOOS=linux GOARCH=amd64 go build \
    -trimpath \
    -ldflags="-s -w" \
    -o /out/backup-agent \
    ./cmd/agent

FROM alpine:3.21

RUN apk add --no-cache \
        ca-certificates \
        mariadb-client \
        postgresql-client \
        tzdata \
        wget \
    && addgroup -S agent \
    && adduser -S -G agent agent \
    && mkdir -p /var/lib/backup-agent/buffer /var/lib/backup-agent/state \
    && chown -R agent:agent /var/lib/backup-agent

COPY --from=build /out/backup-agent /usr/local/bin/backup-agent

USER agent
WORKDIR /home/agent

ENV AGENT_BUFFER_DIR=/var/lib/backup-agent/buffer
ENV AGENT_STATE_DIR=/var/lib/backup-agent/state
ENV AGENT_HEALTH_ADDRESS=0.0.0.0:8081

EXPOSE 8081

HEALTHCHECK --interval=30s --timeout=5s --start-period=15s --retries=3 \
  CMD wget -qO- http://127.0.0.1:8081/healthz >/dev/null || exit 1

ENTRYPOINT ["/usr/local/bin/backup-agent"]
