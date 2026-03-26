#!/bin/sh
set -eu

API_BASE_URL="${SMOKE_API_URL:-http://localhost:8000/api/v1}"
WEB_URL="${SMOKE_WEB_URL:-http://localhost:4200}"
AGENT_URL="${SMOKE_AGENT_URL:-http://localhost:8081}"
EDGE_URL="${SMOKE_EDGE_URL:-}"

check_json() {
  name="$1"
  url="$2"
  pattern="$3"

  printf 'Checking %s: %s\n' "$name" "$url"
  body="$(curl --fail --silent --show-error "$url")"
  printf '%s' "$body" | grep -Fq "$pattern"
}

check_head() {
  name="$1"
  url="$2"

  printf 'Checking %s: %s\n' "$name" "$url"
  curl --fail --silent --show-error --head "$url" >/dev/null
}

check_status() {
  name="$1"
  url="$2"
  expected_one="$3"
  expected_two="$4"

  printf 'Checking %s: %s\n' "$name" "$url"
  status="$(curl --silent --show-error --output /dev/null --write-out '%{http_code}' "$url")"
  [ "$status" = "$expected_one" ] || [ "$status" = "$expected_two" ]
}

check_json "API liveness" "$API_BASE_URL/health/live" '"status":"ok"'
check_json "API readiness" "$API_BASE_URL/health/ready" '"service":"api"'
check_json "API metadata" "$API_BASE_URL/meta" '"capabilities"'
check_head "Web shell" "$WEB_URL"

if curl --silent --show-error --fail "$WEB_URL/healthz" >/dev/null 2>&1; then
  printf 'Checking Web health: %s/healthz\n' "$WEB_URL"
  curl --fail --silent --show-error "$WEB_URL/healthz" >/dev/null
fi

if curl --silent --show-error --fail "$AGENT_URL/healthz" >/dev/null 2>&1; then
  check_json "Agent liveness" "$AGENT_URL/healthz" '"service":"agent"'
  check_status "Agent readiness" "$AGENT_URL/readyz" "200" "503"
fi

if [ -n "$EDGE_URL" ]; then
  check_head "Edge proxy" "$EDGE_URL/healthz"
fi

printf 'Smoke checks passed.\n'
