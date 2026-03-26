package logging

import "testing"

func TestSanitizeAnyRedactsSensitiveMapKeys(t *testing.T) {
	sanitized, ok := sanitizeAny(map[string]any{
		"password": "secret-password",
		"nested": map[string]any{
			"secret_key":      "storage-secret",
			"checksum_sha256": "abc123",
		},
	}).(map[string]any)
	if !ok {
		t.Fatalf("expected sanitized payload to remain a map")
	}

	if sanitized["password"] != "[REDACTED]" {
		t.Fatalf("expected password to be redacted, got %#v", sanitized["password"])
	}

	nested, ok := sanitized["nested"].(map[string]any)
	if !ok {
		t.Fatalf("expected nested payload to remain a map")
	}

	if nested["secret_key"] != "[REDACTED]" {
		t.Fatalf("expected secret_key to be redacted, got %#v", nested["secret_key"])
	}

	if nested["checksum_sha256"] != "abc123" {
		t.Fatalf("expected checksum to remain visible, got %#v", nested["checksum_sha256"])
	}
}
