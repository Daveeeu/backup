package health

import (
	"net/http"
	"net/http/httptest"
	"testing"
)

func TestStateTransitionsAffectReadiness(t *testing.T) {
	state := NewState("1.0.0")

	statusCode, payload := state.readyPayload()
	if statusCode != http.StatusServiceUnavailable {
		t.Fatalf("expected starting status before registration, got %d", statusCode)
	}
	if payload["status"] != "starting" {
		t.Fatalf("expected starting payload, got %#v", payload["status"])
	}

	state.MarkRegistered("agt_123", "workspace-a")
	state.MarkHeartbeat()
	state.MarkJobPoll()

	statusCode, payload = state.readyPayload()
	if statusCode != http.StatusOK {
		t.Fatalf("expected readiness after heartbeat, got %d", statusCode)
	}
	if payload["status"] != "ok" {
		t.Fatalf("expected ok payload, got %#v", payload["status"])
	}
	if payload["agent_id"] != "agt_123" {
		t.Fatalf("expected agent id in readiness payload, got %#v", payload["agent_id"])
	}
}

func TestServerEndpointsExposeLiveAndReadyPayloads(t *testing.T) {
	state := NewState("1.0.0")
	server := NewServer("127.0.0.1:0", state, nilLogger())

	live := httptest.NewRecorder()
	server.server.Handler.ServeHTTP(live, httptest.NewRequest(http.MethodGet, "/healthz", nil))
	if live.Code != http.StatusOK {
		t.Fatalf("expected live endpoint to return 200, got %d", live.Code)
	}

	ready := httptest.NewRecorder()
	server.server.Handler.ServeHTTP(ready, httptest.NewRequest(http.MethodGet, "/readyz", nil))
	if ready.Code != http.StatusServiceUnavailable {
		t.Fatalf("expected ready endpoint to return 503 before heartbeat, got %d", ready.Code)
	}
}
