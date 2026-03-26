package config

import (
	"fmt"
	"os"
	"path/filepath"
	"strconv"
	"strings"
	"time"
)

type Config struct {
	AgentName              string
	ServerURL              string
	RegistrationToken      string
	HeartbeatInterval      time.Duration
	JobPollInterval        time.Duration
	JobPollLimit           int
	BackupConnectTimeout   time.Duration
	BackupDumpTimeout      time.Duration
	BackupProcessTimeout   time.Duration
	BackupUploadTimeout    time.Duration
	RestoreConnectTimeout  time.Duration
	RestoreDownloadTimeout time.Duration
	RestoreProcessTimeout  time.Duration
	RestoreExecuteTimeout  time.Duration
	HTTPTimeout            time.Duration
	LogLevel               string
	HealthAddress          string
	BufferDir              string
	StateDir               string
	EncryptionPassphrase   string
	PGDumpBinary           string
	MySQLDumpBinary        string
	PsqlBinary             string
	MySQLBinary            string
	Labels                 map[string]string
}

func Load() (Config, error) {
	heartbeatInterval, err := durationFromEnv("AGENT_HEARTBEAT_INTERVAL", 15*time.Second)
	if err != nil {
		return Config{}, err
	}

	jobPollInterval, err := durationFromEnv("AGENT_JOB_POLL_INTERVAL", 10*time.Second)
	if err != nil {
		return Config{}, err
	}

	httpTimeout, err := durationFromEnv("AGENT_HTTP_TIMEOUT", 10*time.Second)
	if err != nil {
		return Config{}, err
	}

	backupConnectTimeout, err := durationFromEnv("AGENT_BACKUP_CONNECT_TIMEOUT", 10*time.Second)
	if err != nil {
		return Config{}, err
	}

	backupDumpTimeout, err := durationFromEnv("AGENT_BACKUP_DUMP_TIMEOUT", 30*time.Minute)
	if err != nil {
		return Config{}, err
	}

	backupProcessTimeout, err := durationFromEnv("AGENT_BACKUP_PROCESS_TIMEOUT", 15*time.Minute)
	if err != nil {
		return Config{}, err
	}

	backupUploadTimeout, err := durationFromEnv("AGENT_BACKUP_UPLOAD_TIMEOUT", 15*time.Minute)
	if err != nil {
		return Config{}, err
	}

	restoreConnectTimeout, err := durationFromEnv("AGENT_RESTORE_CONNECT_TIMEOUT", 10*time.Second)
	if err != nil {
		return Config{}, err
	}

	restoreDownloadTimeout, err := durationFromEnv("AGENT_RESTORE_DOWNLOAD_TIMEOUT", 15*time.Minute)
	if err != nil {
		return Config{}, err
	}

	restoreProcessTimeout, err := durationFromEnv("AGENT_RESTORE_PROCESS_TIMEOUT", 15*time.Minute)
	if err != nil {
		return Config{}, err
	}

	restoreExecuteTimeout, err := durationFromEnv("AGENT_RESTORE_EXEC_TIMEOUT", 30*time.Minute)
	if err != nil {
		return Config{}, err
	}

	cfg := Config{
		AgentName:              stringFromEnv("AGENT_NAME", "backup-agent-local"),
		ServerURL:              stringFromEnv("AGENT_SERVER_URL", "http://localhost:8000"),
		RegistrationToken:      strings.TrimSpace(os.Getenv("AGENT_REGISTRATION_TOKEN")),
		HeartbeatInterval:      heartbeatInterval,
		JobPollInterval:        jobPollInterval,
		JobPollLimit:           intFromEnv("AGENT_JOB_POLL_LIMIT", 3),
		BackupConnectTimeout:   backupConnectTimeout,
		BackupDumpTimeout:      backupDumpTimeout,
		BackupProcessTimeout:   backupProcessTimeout,
		BackupUploadTimeout:    backupUploadTimeout,
		RestoreConnectTimeout:  restoreConnectTimeout,
		RestoreDownloadTimeout: restoreDownloadTimeout,
		RestoreProcessTimeout:  restoreProcessTimeout,
		RestoreExecuteTimeout:  restoreExecuteTimeout,
		HTTPTimeout:            httpTimeout,
		LogLevel:               stringFromEnv("AGENT_LOG_LEVEL", "info"),
		HealthAddress:          stringFromEnv("AGENT_HEALTH_ADDRESS", "127.0.0.1:8081"),
		BufferDir:              stringFromEnv("AGENT_BUFFER_DIR", filepath.Join(os.TempDir(), "backup-agent", "buffer")),
		StateDir:               stringFromEnv("AGENT_STATE_DIR", filepath.Join(os.TempDir(), "backup-agent", "state")),
		EncryptionPassphrase:   strings.TrimSpace(os.Getenv("AGENT_ENCRYPTION_PASSPHRASE")),
		PGDumpBinary:           stringFromEnv("AGENT_PG_DUMP_BINARY", "pg_dump"),
		MySQLDumpBinary:        stringFromEnv("AGENT_MYSQLDUMP_BINARY", "mysqldump"),
		PsqlBinary:             stringFromEnv("AGENT_PSQL_BINARY", "psql"),
		MySQLBinary:            stringFromEnv("AGENT_MYSQL_BINARY", "mysql"),
		Labels:                 labelsFromEnv("AGENT_LABELS"),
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

func intFromEnv(key string, fallback int) int {
	value := strings.TrimSpace(os.Getenv(key))
	if value == "" {
		return fallback
	}

	parsed, err := strconv.Atoi(value)
	if err != nil || parsed <= 0 {
		return fallback
	}

	return parsed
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
