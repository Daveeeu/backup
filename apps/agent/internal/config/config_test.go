package config

import (
	"testing"
	"time"
)

func TestLoadUsesDefaults(t *testing.T) {
	t.Setenv("AGENT_ID", "")
	t.Setenv("AGENT_HEARTBEAT_INTERVAL", "")
	t.Setenv("AGENT_LABELS", "")

	cfg, err := Load()
	if err != nil {
		t.Fatalf("Load() returned error: %v", err)
	}

	if cfg.AgentID != "agent-local" {
		t.Fatalf("expected default agent id, got %q", cfg.AgentID)
	}

	if cfg.HeartbeatInterval != 15*time.Second {
		t.Fatalf("expected default heartbeat interval, got %s", cfg.HeartbeatInterval)
	}

	if len(cfg.Labels) != 0 {
		t.Fatalf("expected empty labels, got %#v", cfg.Labels)
	}
}

func TestLoadParsesLabelMap(t *testing.T) {
	t.Setenv("AGENT_LABELS", "environment=staging,role=backup-runner")

	cfg, err := Load()
	if err != nil {
		t.Fatalf("Load() returned error: %v", err)
	}

	if cfg.Labels["environment"] != "staging" {
		t.Fatalf("expected environment label to be staging, got %q", cfg.Labels["environment"])
	}
}
