package identity

import (
	"os"
	"path/filepath"
	"testing"
)

func TestStoreSaveAndLoad(t *testing.T) {
	stateDir := filepath.Join(t.TempDir(), "state")
	if err := EnsureStateDir(stateDir); err != nil {
		t.Fatalf("EnsureStateDir() returned error: %v", err)
	}

	store := NewStore(stateDir)
	state := State{
		AgentID: "01ARZ3NDEKTSV4RRFFQ69G5FAV",
		Credential: Credential{
			ID:     "01ARZ3NDEKTSV4RRFFQ69G5FB0",
			Secret: "secret-value",
		},
		Identity: Identity{
			KeyAlgorithm: "ed25519",
			Fingerprint:  "sha256:test",
			PublicKey:    "public",
			PrivateKey:   "private",
		},
		Workspace: WorkspaceRef{
			ID:   1,
			Name: "Northstar",
			Slug: "northstar",
		},
		RegisteredAt: "2026-03-25T00:00:00Z",
	}

	if err := store.Save(state); err != nil {
		t.Fatalf("Save() returned error: %v", err)
	}

	info, err := os.Stat(store.Path())
	if err != nil {
		t.Fatalf("Stat() returned error: %v", err)
	}

	if info.Mode().Perm() != 0o600 {
		t.Fatalf("expected state file permissions 0600, got %o", info.Mode().Perm())
	}

	loaded, err := store.Load()
	if err != nil {
		t.Fatalf("Load() returned error: %v", err)
	}

	if loaded.AgentID != state.AgentID {
		t.Fatalf("expected agent id %q, got %q", state.AgentID, loaded.AgentID)
	}

	if loaded.Credential.ID != state.Credential.ID {
		t.Fatalf("expected credential id %q, got %q", state.Credential.ID, loaded.Credential.ID)
	}
}
