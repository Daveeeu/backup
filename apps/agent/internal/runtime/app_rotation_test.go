package runtime

import (
	"io"
	"log/slog"
	"path/filepath"
	"testing"

	"backup-agent/internal/controlplane"
	"backup-agent/internal/identity"
)

func TestApplyCredentialRotationPersistsUpdatedState(t *testing.T) {
	stateDir := filepath.Join(t.TempDir(), "state")
	if err := identity.EnsureStateDir(stateDir); err != nil {
		t.Fatalf("EnsureStateDir() returned error: %v", err)
	}

	app := &App{
		logger:     slog.New(slog.NewTextHandler(io.Discard, nil)),
		stateStore: identity.NewStore(stateDir),
	}

	initialState := identity.State{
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

	if err := app.stateStore.Save(initialState); err != nil {
		t.Fatalf("Save() returned error: %v", err)
	}

	updatedState, err := app.applyCredentialRotation(initialState, controlplane.RotateCredentialResult{
		CredentialID:         "cred-02",
		Credential:           "secret-02",
		PreviousCredentialID: "cred-01",
	})
	if err != nil {
		t.Fatalf("applyCredentialRotation() returned error: %v", err)
	}

	if updatedState.Credential.ID != "cred-02" {
		t.Fatalf("expected updated credential id %q, got %q", "cred-02", updatedState.Credential.ID)
	}

	loadedState, err := app.stateStore.Load()
	if err != nil {
		t.Fatalf("Load() returned error: %v", err)
	}

	if loadedState.Credential.ID != "cred-02" {
		t.Fatalf("expected persisted credential id %q, got %q", "cred-02", loadedState.Credential.ID)
	}
}
