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

	if cfg.BackupConnectTimeout != 10*time.Second {
		t.Fatalf("expected default backup connect timeout, got %s", cfg.BackupConnectTimeout)
	}

	if cfg.BackupDumpTimeout != 30*time.Minute {
		t.Fatalf("expected default backup dump timeout, got %s", cfg.BackupDumpTimeout)
	}

	if cfg.BackupProcessTimeout != 15*time.Minute {
		t.Fatalf("expected default backup process timeout, got %s", cfg.BackupProcessTimeout)
	}

	if cfg.BackupUploadTimeout != 15*time.Minute {
		t.Fatalf("expected default backup upload timeout, got %s", cfg.BackupUploadTimeout)
	}

	if cfg.RestoreConnectTimeout != 10*time.Second {
		t.Fatalf("expected default restore connect timeout, got %s", cfg.RestoreConnectTimeout)
	}

	if cfg.RestoreDownloadTimeout != 15*time.Minute {
		t.Fatalf("expected default restore download timeout, got %s", cfg.RestoreDownloadTimeout)
	}

	if cfg.RestoreProcessTimeout != 15*time.Minute {
		t.Fatalf("expected default restore process timeout, got %s", cfg.RestoreProcessTimeout)
	}

	if cfg.RestoreExecuteTimeout != 30*time.Minute {
		t.Fatalf("expected default restore execute timeout, got %s", cfg.RestoreExecuteTimeout)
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
