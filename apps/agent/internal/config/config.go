package config

import (
	"fmt"
	"os"
	"strings"
	"time"
)

type Config struct {
	AgentID           string
	TenantSlug        string
	ServerURL         string
	HeartbeatInterval time.Duration
	LogLevel          string
	BufferDir         string
	Labels            map[string]string
}

func Load() (Config, error) {
	heartbeatInterval, err := durationFromEnv("AGENT_HEARTBEAT_INTERVAL", 15*time.Second)
	if err != nil {
		return Config{}, err
	}

	cfg := Config{
		AgentID:           stringFromEnv("AGENT_ID", "agent-local"),
		TenantSlug:        stringFromEnv("AGENT_TENANT_SLUG", "demo-tenant"),
		ServerURL:         stringFromEnv("AGENT_SERVER_URL", "http://localhost:8000"),
		HeartbeatInterval: heartbeatInterval,
		LogLevel:          stringFromEnv("AGENT_LOG_LEVEL", "info"),
		BufferDir:         stringFromEnv("AGENT_BUFFER_DIR", "/tmp/backup-agent"),
		Labels:            labelsFromEnv("AGENT_LABELS"),
	}

	return cfg, nil
}

func stringFromEnv(key string, fallback string) string {
	value := strings.TrimSpace(os.Getenv(key))
	if value == "" {
		return fallback
	}

	return value
}

func durationFromEnv(key string, fallback time.Duration) (time.Duration, error) {
	value := strings.TrimSpace(os.Getenv(key))
	if value == "" {
		return fallback, nil
	}

	parsed, err := time.ParseDuration(value)
	if err != nil {
		return 0, fmt.Errorf("%s must be a valid duration: %w", key, err)
	}

	return parsed, nil
}

func labelsFromEnv(key string) map[string]string {
	raw := strings.TrimSpace(os.Getenv(key))
	if raw == "" {
		return map[string]string{}
	}

	labels := map[string]string{}

	for _, entry := range strings.Split(raw, ",") {
		parts := strings.SplitN(strings.TrimSpace(entry), "=", 2)
		if len(parts) != 2 {
			continue
		}

		labelKey := strings.TrimSpace(parts[0])
		labelValue := strings.TrimSpace(parts[1])
		if labelKey == "" || labelValue == "" {
			continue
		}

		labels[labelKey] = labelValue
	}

	return labels
}
