package config

import (
	"testing"
	"time"
)

func TestLoadUsesDefaults(t *testing.T) {
	t.Setenv("AGENT_NAME", "")
	t.Setenv("AGENT_HEARTBEAT_INTERVAL", "")
	t.Setenv("AGENT_HTTP_TIMEOUT", "")
	t.Setenv("AGENT_LABELS", "")

	cfg, err := Load()
	if err != nil {
		t.Fatalf("Load() returned error: %v", err)
	}

	if cfg.AgentName != "backup-agent-local" {
		t.Fatalf("expected default agent name, got %q", cfg.AgentName)
	}

	if cfg.HeartbeatInterval != 15*time.Second {
		t.Fatalf("expected default heartbeat interval, got %s", cfg.HeartbeatInterval)
	}

	if cfg.JobPollInterval != 10*time.Second {
		t.Fatalf("expected default job poll interval, got %s", cfg.JobPollInterval)
	}

	if cfg.JobPollLimit != 3 {
		t.Fatalf("expected default job poll limit, got %d", cfg.JobPollLimit)
	}

	if cfg.HTTPTimeout != 10*time.Second {
		t.Fatalf("expected default http timeout, got %s", cfg.HTTPTimeout)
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
