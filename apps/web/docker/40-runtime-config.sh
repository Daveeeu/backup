#!/bin/sh
set -eu

cat > /usr/share/nginx/html/runtime-config.js <<EOF
window.__APP_CONFIG__ = {
  appName: '${APP_NAME:-Backup Platform Console}',
  apiBaseUrl: '${APP_API_BASE_URL:-/api/v1}',
  agentRelayUrl: '${APP_AGENT_RELAY_URL:-ws://localhost/ws/agent}',
};
EOF
