package controlplane

import (
	"context"
	"io"
	"log/slog"
	"net/http"
	"net/http/httptest"
	"testing"
	"time"

	"backup-agent/internal/config"
	"backup-agent/internal/identity"
)

func TestClientCheckInParsesCredentialRotationAdvice(t *testing.T) {
	server := httptest.NewServer(http.HandlerFunc(func(writer http.ResponseWriter, request *http.Request) {
		if request.URL.Path != "/api/v1/agents/check-in" {
			t.Fatalf("unexpected path %q", request.URL.Path)
		}

		writer.Header().Set("Content-Type", "application/json")
		_, _ = writer.Write([]byte(`{"success":true,"data":{"agent":{"id":"agent-01","status":"active"},"checked_in_at":"2026-03-27T12:00:00Z","credential":{"id":"cred-01","rotation_recommended":true,"rotation_reason":"legacy_hash"}}}`))
	}))
	defer server.Close()

	client := New(config.Config{
		ServerURL:   server.URL,
		HTTPTimeout: time.Second,
	}, slog.New(slog.NewTextHandler(io.Discard, nil)))

	result, err := client.CheckIn(context.Background(), identity.State{
		AgentID: "agent-01",
		Credential: identity.Credential{
			ID:     "cred-01",
			Secret: "secret-01",
		},
	}, Descriptor{
		Hostname: "agent.internal",
		Platform: "linux/amd64",
		Version:  "0.2.0",
	})
	if err != nil {
		t.Fatalf("CheckIn() returned error: %v", err)
	}

	if !result.Rotation.Recommended {
		t.Fatalf("expected credential rotation recommendation")
	}

	if result.Rotation.Reason != "legacy_hash" {
		t.Fatalf("expected rotation reason %q, got %q", "legacy_hash", result.Rotation.Reason)
	}
}

func TestClientRotateCredentialReturnsNewSecret(t *testing.T) {
	server := httptest.NewServer(http.HandlerFunc(func(writer http.ResponseWriter, request *http.Request) {
		if request.URL.Path != "/api/v1/agents/credentials/rotate" {
			t.Fatalf("unexpected path %q", request.URL.Path)
		}

		writer.Header().Set("Content-Type", "application/json")
		_, _ = writer.Write([]byte(`{"success":true,"data":{"credential":{"id":"cred-02","secret":"secret-02","previous_credential_id":"cred-01"}}}`))
	}))
	defer server.Close()

	client := New(config.Config{
		ServerURL:   server.URL,
		HTTPTimeout: time.Second,
	}, slog.New(slog.NewTextHandler(io.Discard, nil)))

	result, err := client.RotateCredential(context.Background(), identity.State{
		AgentID: "agent-01",
		Credential: identity.Credential{
			ID:     "cred-01",
			Secret: "secret-01",
		},
	})
	if err != nil {
		t.Fatalf("RotateCredential() returned error: %v", err)
	}

	if result.CredentialID != "cred-02" {
		t.Fatalf("expected credential id %q, got %q", "cred-02", result.CredentialID)
	}

	if result.Credential != "secret-02" {
		t.Fatalf("expected rotated credential secret to be returned")
	}

	if result.PreviousCredentialID != "cred-01" {
		t.Fatalf("expected previous credential id %q, got %q", "cred-01", result.PreviousCredentialID)
	}
}
