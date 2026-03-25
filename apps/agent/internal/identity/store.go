package identity

import (
	"encoding/json"
	"fmt"
	"os"
	"path/filepath"
)

type Store struct {
	path string
}

func NewStore(stateDir string) *Store {
	return &Store{
		path: filepath.Join(stateDir, "state.json"),
	}
}

func EnsureStateDir(path string) error {
	if err := os.MkdirAll(path, 0o700); err != nil {
		return err
	}

	return os.Chmod(path, 0o700)
}

func (store *Store) Path() string {
	return store.path
}

func (store *Store) Load() (State, error) {
	info, err := os.Stat(store.path)
	if err != nil {
		return State{}, err
	}

	if info.Mode().Perm()&0o077 != 0 {
		return State{}, fmt.Errorf("state file permissions are too open for %s", store.path)
	}

	data, err := os.ReadFile(store.path)
	if err != nil {
		return State{}, err
	}

	var state State
	if err := json.Unmarshal(data, &state); err != nil {
		return State{}, err
	}

	return state, nil
}

func (store *Store) Save(state State) error {
	data, err := json.MarshalIndent(state, "", "  ")
	if err != nil {
		return err
	}

	return os.WriteFile(store.path, data, 0o600)
}
