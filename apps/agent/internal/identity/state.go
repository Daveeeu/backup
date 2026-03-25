package identity

import (
	"crypto/ed25519"
	"crypto/rand"
	"crypto/sha256"
	"encoding/base64"
	"encoding/hex"
)

type State struct {
	AgentID      string       `json:"agent_id"`
	Credential   Credential   `json:"credential"`
	Identity     Identity     `json:"identity"`
	Workspace    WorkspaceRef `json:"workspace"`
	RegisteredAt string       `json:"registered_at"`
}

type Credential struct {
	ID     string `json:"id"`
	Secret string `json:"secret"`
}

type WorkspaceRef struct {
	ID   int64  `json:"id"`
	Name string `json:"name"`
	Slug string `json:"slug"`
}

type Identity struct {
	KeyAlgorithm string `json:"key_algorithm"`
	Fingerprint  string `json:"fingerprint"`
	PublicKey    string `json:"public_key"`
	PrivateKey   string `json:"private_key"`
}

func Generate() (Identity, error) {
	publicKey, privateKey, err := ed25519.GenerateKey(rand.Reader)
	if err != nil {
		return Identity{}, err
	}

	fingerprint := sha256.Sum256(publicKey)

	return Identity{
		KeyAlgorithm: "ed25519",
		Fingerprint:  "sha256:" + hex.EncodeToString(fingerprint[:]),
		PublicKey:    base64.StdEncoding.EncodeToString(publicKey),
		PrivateKey:   base64.StdEncoding.EncodeToString(privateKey.Seed()),
	}, nil
}
