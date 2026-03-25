package jobs

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"log/slog"
	"os"
	"path"
	"path/filepath"
	"strings"
	"time"
)

type Type string

const (
	TypeBackupDatabase Type = "backup_database"
	TypeTestConnection Type = "test_connection"
	TypeVerifyBackup   Type = "verify_backup"
	TypeRestoreDB      Type = "restore_database"
)

type Job struct {
	ID           string         `json:"id"`
	Type         Type           `json:"job_type"`
	Status       string         `json:"status"`
	Payload      Payload        `json:"payload"`
	Policy       *PolicySummary `json:"policy,omitempty"`
	QueuedAt     string         `json:"queued_at,omitempty"`
	DispatchedAt string         `json:"dispatched_at,omitempty"`
}

type Payload struct {
	Policy             PolicyPayload      `json:"policy"`
	DatabaseConnection DatabaseConnection `json:"database_connection"`
	StorageTarget      StorageTarget      `json:"storage_target"`
}

type PolicySummary struct {
	ID           int64  `json:"id"`
	Name         string `json:"name"`
	BackupType   string `json:"backup_type"`
	ScheduleType string `json:"schedule_type"`
}

type PolicyPayload struct {
	ID                 int64  `json:"id"`
	Name               string `json:"name"`
	BackupType         string `json:"backup_type"`
	RetentionDays      int    `json:"retention_days"`
	CompressionEnabled bool   `json:"compression_enabled"`
	EncryptionEnabled  bool   `json:"encryption_enabled"`
}

type DatabaseConnection struct {
	ID       int64  `json:"id"`
	Name     string `json:"name"`
	Driver   string `json:"driver"`
	Host     string `json:"host"`
	Port     int    `json:"port"`
	Database string `json:"database"`
	Username string `json:"username"`
	Password string `json:"password"`
	SSLMode  string `json:"ssl_mode"`
}

type StorageTarget struct {
	ID        int64  `json:"id"`
	Name      string `json:"name"`
	Provider  string `json:"provider"`
	Bucket    string `json:"bucket"`
	Region    string `json:"region"`
	Endpoint  string `json:"endpoint"`
	AccessKey string `json:"access_key"`
	SecretKey string `json:"secret_key"`
	Prefix    string `json:"prefix"`
}

type ExecutionResult struct {
	StatusMessage string
	Result        map[string]any
}

type ProgressReporter interface {
	ReportProgress(ctx context.Context, job Job, progress int, statusMessage string, result map[string]any) error
}

type ProgressReporterFunc func(ctx context.Context, job Job, progress int, statusMessage string, result map[string]any) error

func (fn ProgressReporterFunc) ReportProgress(
	ctx context.Context,
	job Job,
	progress int,
	statusMessage string,
	result map[string]any,
) error {
	return fn(ctx, job, progress, statusMessage, result)
}

type WorkflowError struct {
	Code      string
	Message   string
	Retryable bool
}

func (err *WorkflowError) Error() string {
	return err.Message
}

func IsRetryable(err error) bool {
	var workflowError *WorkflowError

	return errors.As(err, &workflowError) && workflowError.Retryable
}

type Runner struct {
	bufferDir string
	logger    *slog.Logger
}

func NewRunner(bufferDir string, logger *slog.Logger) *Runner {
	return &Runner{
		bufferDir: bufferDir,
		logger:    logger,
	}
}

func (runner *Runner) Execute(ctx context.Context, job Job, reporter ProgressReporter) (ExecutionResult, error) {
	if err := validate(job); err != nil {
		return ExecutionResult{}, err
	}

	switch job.Type {
	case TypeBackupDatabase:
		return runner.executeBackupDatabase(ctx, job, reporter)
	case TypeTestConnection:
		return runner.executeConnectionTest(ctx, job, reporter)
	case TypeVerifyBackup:
		return runner.executeVerifyBackup(ctx, job, reporter)
	case TypeRestoreDB:
		return ExecutionResult{}, &WorkflowError{
			Code:      "not_implemented",
			Message:   "restore_database is reserved but not implemented in this foundation build",
			Retryable: false,
		}
	default:
		return ExecutionResult{}, &WorkflowError{
			Code:      "unsupported_job_type",
			Message:   fmt.Sprintf("job type %q is not supported by this agent", job.Type),
			Retryable: false,
		}
	}
}

func validate(job Job) error {
	if strings.TrimSpace(job.ID) == "" {
		return &WorkflowError{
			Code:      "invalid_job_id",
			Message:   "job identifier is required",
			Retryable: false,
		}
	}

	switch job.Type {
	case TypeBackupDatabase, TypeTestConnection, TypeVerifyBackup, TypeRestoreDB:
	default:
		return &WorkflowError{
			Code:      "unsupported_job_type",
			Message:   fmt.Sprintf("job type %q is not supported by this agent", job.Type),
			Retryable: false,
		}
	}

	if err := requireFields(map[string]string{
		"database_connection.driver":   job.Payload.DatabaseConnection.Driver,
		"database_connection.host":     job.Payload.DatabaseConnection.Host,
		"database_connection.database": job.Payload.DatabaseConnection.Database,
		"database_connection.username": job.Payload.DatabaseConnection.Username,
		"storage_target.provider":      job.Payload.StorageTarget.Provider,
		"storage_target.bucket":        job.Payload.StorageTarget.Bucket,
	}); err != nil {
		return err
	}

	if job.Payload.DatabaseConnection.Port <= 0 || job.Payload.DatabaseConnection.Port > 65535 {
		return &WorkflowError{
			Code:      "invalid_database_port",
			Message:   "database_connection.port must be a valid network port",
			Retryable: false,
		}
	}

	if job.Type == TypeBackupDatabase && strings.TrimSpace(job.Payload.StorageTarget.SecretKey) == "" {
		return &WorkflowError{
			Code:      "missing_storage_secret",
			Message:   "storage_target.secret_key is required for backup_database jobs",
			Retryable: false,
		}
	}

	return nil
}

func requireFields(fields map[string]string) error {
	for field, value := range fields {
		if strings.TrimSpace(value) == "" {
			return &WorkflowError{
				Code:      "missing_required_field",
				Message:   fmt.Sprintf("%s is required", field),
				Retryable: false,
			}
		}
	}

	return nil
}

func (runner *Runner) executeBackupDatabase(
	ctx context.Context,
	job Job,
	reporter ProgressReporter,
) (ExecutionResult, error) {
	baseResult := map[string]any{
		"mode":             "foundation_placeholder",
		"workflow":         string(job.Type),
		"database_driver":  job.Payload.DatabaseConnection.Driver,
		"database_name":    job.Payload.DatabaseConnection.Database,
		"storage_provider": job.Payload.StorageTarget.Provider,
		"bucket":           job.Payload.StorageTarget.Bucket,
	}

	if err := reporter.ReportProgress(ctx, job, 15, "Validated backup workflow input.", cloneMap(baseResult)); err != nil {
		return ExecutionResult{}, err
	}

	manifestPath, artifactKey, err := runner.writeManifest(job, baseResult)
	if err != nil {
		return ExecutionResult{}, &WorkflowError{
			Code:      "manifest_write_failed",
			Message:   fmt.Sprintf("could not persist workflow manifest: %v", err),
			Retryable: true,
		}
	}

	result := cloneMap(baseResult)
	result["artifact_key"] = artifactKey
	result["manifest_path"] = manifestPath
	result["completed_at"] = time.Now().UTC().Format(time.RFC3339)

	if err := reporter.ReportProgress(ctx, job, 70, "Prepared backup manifest and storage destination metadata.", cloneMap(result)); err != nil {
		return ExecutionResult{}, err
	}

	runner.logger.Info(
		"executed backup_database foundation workflow",
		slog.String("job_id", job.ID),
		slog.String("artifact_key", artifactKey),
		slog.String("manifest_path", manifestPath),
	)

	return ExecutionResult{
		StatusMessage: "Backup workflow foundation completed.",
		Result:        result,
	}, nil
}

func (runner *Runner) executeConnectionTest(
	ctx context.Context,
	job Job,
	reporter ProgressReporter,
) (ExecutionResult, error) {
	result := map[string]any{
		"mode":              "foundation_placeholder",
		"workflow":          string(job.Type),
		"database_host":     job.Payload.DatabaseConnection.Host,
		"database_port":     job.Payload.DatabaseConnection.Port,
		"storage_bucket":    job.Payload.StorageTarget.Bucket,
		"storage_endpoint":  job.Payload.StorageTarget.Endpoint,
		"validated_at":      time.Now().UTC().Format(time.RFC3339),
		"validation_status": "input_validated",
	}

	if err := reporter.ReportProgress(ctx, job, 50, "Validated connection metadata for a future active probe.", cloneMap(result)); err != nil {
		return ExecutionResult{}, err
	}

	return ExecutionResult{
		StatusMessage: "Connection test workflow foundation completed.",
		Result:        result,
	}, nil
}

func (runner *Runner) executeVerifyBackup(
	ctx context.Context,
	job Job,
	reporter ProgressReporter,
) (ExecutionResult, error) {
	result := map[string]any{
		"mode":                "foundation_placeholder",
		"workflow":            string(job.Type),
		"storage_provider":    job.Payload.StorageTarget.Provider,
		"bucket":              job.Payload.StorageTarget.Bucket,
		"verification_status": "metadata_validated",
		"validated_at":        time.Now().UTC().Format(time.RFC3339),
	}

	if err := reporter.ReportProgress(ctx, job, 40, "Validated backup verification metadata.", cloneMap(result)); err != nil {
		return ExecutionResult{}, err
	}

	return ExecutionResult{
		StatusMessage: "Backup verification foundation completed.",
		Result:        result,
	}, nil
}

func (runner *Runner) writeManifest(job Job, result map[string]any) (string, string, error) {
	payload := cloneMap(result)
	payload["job_id"] = job.ID
	payload["policy_name"] = job.Payload.Policy.Name

	manifestPath := filepath.Join(runner.bufferDir, fmt.Sprintf("%s-manifest.json", job.ID))
	artifactKey := buildArtifactKey(job)

	bytes, err := json.MarshalIndent(payload, "", "  ")
	if err != nil {
		return "", "", err
	}

	if err := os.WriteFile(manifestPath, bytes, 0o600); err != nil {
		return "", "", err
	}

	return manifestPath, artifactKey, nil
}

func buildArtifactKey(job Job) string {
	prefix := strings.TrimSpace(job.Payload.StorageTarget.Prefix)
	filename := fmt.Sprintf("%s-%s-foundation.json", job.Payload.DatabaseConnection.Database, job.ID)

	if prefix == "" {
		return filename
	}

	return path.Join(prefix, filename)
}

func cloneMap(input map[string]any) map[string]any {
	output := make(map[string]any, len(input))

	for key, value := range input {
		output[key] = value
	}

	return output
}
