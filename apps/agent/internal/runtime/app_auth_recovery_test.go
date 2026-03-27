package runtime

import (
	"io"
	"log/slog"
	"path/filepath"
	"testing"

	"backup-agent/internal/controlplane"
	"backup-agent/internal/identity"
)

func TestRecoverCredentialStateFromDiskLoadsReplacementCredential(t *testing.T) {
	stateDir := filepath.Join(t.TempDir(), "state")
	if err := identity.EnsureStateDir(stateDir); err != nil {
		t.Fatalf("EnsureStateDir() returned error: %v", err)
	}

	app := &App{
		logger:     slog.New(slog.NewTextHandler(io.Discard, nil)),
		stateStore: identity.NewStore(stateDir),
	}

	inMemoryState := identity.State{
		AgentID: "agent-01",
		Credential: identity.Credential{
			ID:     "cred-01",
			Secret: "secret-01",
		},
		Workspace: identity.WorkspaceRef{
			ID:   1,
			Name: "Northstar",
			Slug: "northstar",
		},
	}

	replacementState := inMemoryState
	replacementState.Credential = identity.Credential{
		ID:     "cred-02",
		Secret: "secret-02",
	}

	if err := app.stateStore.Save(replacementState); err != nil {
		t.Fatalf("Save() returned error: %v", err)
	}

	recoveredState, recovered, err := app.recoverCredentialStateFromDisk(
		"heartbeat",
		inMemoryState,
		&controlplane.RequestError{
			Path:    "/api/v1/agents/check-in",
			Status:  401,
			Code:    "agent_credential_superseded",
			Message: "The agent credential has been superseded by a rotated credential.",
		},
	)
	if err != nil {
		t.Fatalf("recoverCredentialStateFromDisk() returned error: %v", err)
	}

	if !recovered {
		t.Fatalf("expected credential recovery to succeed")
	}

	if recoveredState.Credential.ID != "cred-02" {
		t.Fatalf("expected replacement credential id %q, got %q", "cred-02", recoveredState.Credential.ID)
	}
}

func TestRecoverCredentialStateFromDiskSkipsWhenCredentialDidNotChange(t *testing.T) {
	stateDir := filepath.Join(t.TempDir(), "state")
	if err := identity.EnsureStateDir(stateDir); err != nil {
		t.Fatalf("EnsureStateDir() returned error: %v", err)
	}

	app := &App{
		logger:     slog.New(slog.NewTextHandler(io.Discard, nil)),
		stateStore: identity.NewStore(stateDir),
	}

	currentState := identity.State{
		AgentID: "agent-01",
		Credential: identity.Credential{
			ID:     "cred-01",
			Secret: "secret-01",
		},
		Workspace: identity.WorkspaceRef{
			ID:   1,
			Name: "Northstar",
			Slug: "northstar",
		},
	}

	if err := app.stateStore.Save(currentState); err != nil {
		t.Fatalf("Save() returned error: %v", err)
	}

	_, recovered, err := app.recoverCredentialStateFromDisk(
		"job poll",
		currentState,
		&controlplane.RequestError{
			Path:    "/api/v1/agents/jobs/poll",
			Status:  401,
			Code:    "agent_credential_revoked",
			Message: "The agent credential has been revoked.",
		},
	)
	if err != nil {
		t.Fatalf("recoverCredentialStateFromDisk() returned error: %v", err)
	}

	if recovered {
		t.Fatalf("expected recovery to be skipped when the on-disk credential did not change")
	}
}
