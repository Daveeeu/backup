package jobs

import (
	"context"
	"errors"
	"fmt"
	"log/slog"
	"strings"

	"backup-agent/internal/backup"
	"backup-agent/internal/config"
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

type Artifact struct {
	Name                 string         `json:"name"`
	StorageProvider      string         `json:"storage_provider"`
	StorageBucket        string         `json:"storage_bucket"`
	StorageRegion        string         `json:"storage_region,omitempty"`
	StorageEndpoint      string         `json:"storage_endpoint,omitempty"`
	StoragePath          string         `json:"storage_path"`
	SizeBytes            int64          `json:"size_bytes"`
	ChecksumSHA256       string         `json:"checksum_sha256"`
	CompressionAlgorithm string         `json:"compression_algorithm,omitempty"`
	EncryptionAlgorithm  string         `json:"encryption_algorithm,omitempty"`
	EncryptionVersion    string         `json:"encryption_version,omitempty"`
	Metadata             map[string]any `json:"metadata,omitempty"`
	UploadedAt           string         `json:"uploaded_at"`
}

type ExecutionResult struct {
	StatusMessage string
	Result        map[string]any
	Artifacts     []Artifact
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

func AsWorkflowError(err error) *WorkflowError {
	var workflowError *WorkflowError
	if !errors.As(err, &workflowError) {
		return nil
	}

	return workflowError
}

type workflowExecutor interface {
	RunBackup(ctx context.Context, input backup.Input, reporter backup.StepReporter) (backup.ArtifactMetadata, error)
	TestConnection(ctx context.Context, input backup.Input, reporter backup.StepReporter) (map[string]any, error)
}

type Runner struct {
	logger   *slog.Logger
	executor workflowExecutor
}

func NewRunner(cfg config.Config, logger *slog.Logger) *Runner {
	return NewRunnerWithExecutor(
		logger,
		backup.NewExecutor(backup.Options{
			BufferDir:            cfg.BufferDir,
			HTTPTimeout:          cfg.HTTPTimeout,
			ConnectTimeout:       cfg.BackupConnectTimeout,
			DumpTimeout:          cfg.BackupDumpTimeout,
			ProcessTimeout:       cfg.BackupProcessTimeout,
			UploadTimeout:        cfg.BackupUploadTimeout,
			EncryptionPassphrase: cfg.EncryptionPassphrase,
			PGDumpBinary:         cfg.PGDumpBinary,
			MySQLDumpBinary:      cfg.MySQLDumpBinary,
		}, logger),
	)
}

func NewRunnerWithExecutor(logger *slog.Logger, executor workflowExecutor) *Runner {
	return &Runner{
		logger:   logger,
		executor: executor,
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
		"storage_target.access_key":    job.Payload.StorageTarget.AccessKey,
		"storage_target.secret_key":    job.Payload.StorageTarget.SecretKey,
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
	artifact, err := runner.executor.RunBackup(
		ctx,
		runner.backupInput(job),
		backup.StepReporterFunc(func(stepCtx context.Context, update backup.StepUpdate) error {
			return reporter.ReportProgress(stepCtx, job, update.Progress, update.StatusMessage, map[string]any{
				"step":    update.Step,
				"details": update.Details,
			})
		}),
	)
	if err != nil {
		return ExecutionResult{}, runner.mapWorkflowError(err)
	}

	artifactPayload := Artifact{
		Name:                 artifact.Name,
		StorageProvider:      artifact.StorageProvider,
		StorageBucket:        artifact.StorageBucket,
		StorageRegion:        artifact.StorageRegion,
		StorageEndpoint:      artifact.StorageEndpoint,
		StoragePath:          artifact.StoragePath,
		SizeBytes:            artifact.SizeBytes,
		ChecksumSHA256:       artifact.ChecksumSHA256,
		CompressionAlgorithm: artifact.CompressionAlgorithm,
		EncryptionAlgorithm:  artifact.EncryptionAlgorithm,
		EncryptionVersion:    artifact.EncryptionVersion,
		Metadata:             artifact.Metadata,
		UploadedAt:           artifact.UploadedAt.Format(timeFormat()),
	}

	result := map[string]any{
		"workflow":            string(job.Type),
		"database_driver":     job.Payload.DatabaseConnection.Driver,
		"database_name":       job.Payload.DatabaseConnection.Database,
		"storage_provider":    job.Payload.StorageTarget.Provider,
		"storage_bucket":      artifact.StorageBucket,
		"storage_path":        artifact.StoragePath,
		"checksum_sha256":     artifact.ChecksumSHA256,
		"size_bytes":          artifact.SizeBytes,
		"compression_enabled": job.Payload.Policy.CompressionEnabled,
		"encryption_enabled":  job.Payload.Policy.EncryptionEnabled,
		"artifact_count":      1,
	}

	runner.logger.Info(
		"backup_database workflow completed",
		slog.String("job_id", job.ID),
		slog.String("storage_path", artifact.StoragePath),
		slog.String("checksum_sha256", artifact.ChecksumSHA256),
	)

	return ExecutionResult{
		StatusMessage: "Backup artifact uploaded successfully.",
		Result:        result,
		Artifacts:     []Artifact{artifactPayload},
	}, nil
}

func (runner *Runner) executeConnectionTest(
	ctx context.Context,
	job Job,
	reporter ProgressReporter,
) (ExecutionResult, error) {
	result, err := runner.executor.TestConnection(
		ctx,
		runner.backupInput(job),
		backup.StepReporterFunc(func(stepCtx context.Context, update backup.StepUpdate) error {
			return reporter.ReportProgress(stepCtx, job, update.Progress, update.StatusMessage, map[string]any{
				"step":    update.Step,
				"details": update.Details,
			})
		}),
	)
	if err != nil {
		return ExecutionResult{}, runner.mapWorkflowError(err)
	}

	return ExecutionResult{
		StatusMessage: "Connection test completed successfully.",
		Result:        result,
	}, nil
}

func (runner *Runner) executeVerifyBackup(
	ctx context.Context,
	job Job,
	reporter ProgressReporter,
) (ExecutionResult, error) {
	result := map[string]any{
		"workflow":            string(job.Type),
		"storage_provider":    job.Payload.StorageTarget.Provider,
		"storage_bucket":      job.Payload.StorageTarget.Bucket,
		"verification_status": "metadata_validation_only",
	}

	if err := reporter.ReportProgress(ctx, job, 40, "Validated backup verification metadata.", result); err != nil {
		return ExecutionResult{}, err
	}

	return ExecutionResult{
		StatusMessage: "Backup verification foundation completed.",
		Result:        result,
	}, nil
}

func (runner *Runner) backupInput(job Job) backup.Input {
	return backup.Input{
		JobID: job.ID,
		Policy: backup.PolicyOptions{
			Name:               job.Payload.Policy.Name,
			RetentionDays:      job.Payload.Policy.RetentionDays,
			CompressionEnabled: job.Payload.Policy.CompressionEnabled,
			EncryptionEnabled:  job.Payload.Policy.EncryptionEnabled,
		},
		Database: backup.DatabaseTarget{
			Driver:   job.Payload.DatabaseConnection.Driver,
			Host:     job.Payload.DatabaseConnection.Host,
			Port:     job.Payload.DatabaseConnection.Port,
			Database: job.Payload.DatabaseConnection.Database,
			Username: job.Payload.DatabaseConnection.Username,
			Password: job.Payload.DatabaseConnection.Password,
			SSLMode:  job.Payload.DatabaseConnection.SSLMode,
		},
		Storage: backup.StorageTarget{
			Provider:  job.Payload.StorageTarget.Provider,
			Bucket:    job.Payload.StorageTarget.Bucket,
			Region:    job.Payload.StorageTarget.Region,
			Endpoint:  job.Payload.StorageTarget.Endpoint,
			AccessKey: job.Payload.StorageTarget.AccessKey,
			SecretKey: job.Payload.StorageTarget.SecretKey,
			Prefix:    job.Payload.StorageTarget.Prefix,
		},
	}
}

func (runner *Runner) mapWorkflowError(err error) error {
	var stepErr *backup.StepError
	if errors.As(err, &stepErr) {
		return &WorkflowError{
			Code:      stepErr.Code,
			Message:   stepErr.Message,
			Retryable: stepErr.Retryable,
		}
	}

	return err
}

func timeFormat() string {
	return "2006-01-02T15:04:05Z07:00"
}
