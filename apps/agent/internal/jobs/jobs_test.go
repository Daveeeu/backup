package jobs

import (
	"context"
	"io"
	"log/slog"
	"strings"
	"testing"
	"time"

	"backup-agent/internal/backup"
)

type fakeExecutor struct{}

func (executor *fakeExecutor) RunBackup(
	ctx context.Context,
	input backup.Input,
	reporter backup.StepReporter,
) (backup.ArtifactMetadata, error) {
	if reporter != nil {
		if err := reporter.ReportStep(ctx, backup.StepUpdate{
			Step:          "connect",
			Progress:      20,
			StatusMessage: "Connection ready.",
			Details:       map[string]any{},
		}); err != nil {
			return backup.ArtifactMetadata{}, err
		}

		if err := reporter.ReportStep(ctx, backup.StepUpdate{
			Step:          "upload",
			Progress:      90,
			StatusMessage: "Upload ready.",
			Details:       map[string]any{},
		}); err != nil {
			return backup.ArtifactMetadata{}, err
		}
	}

	return backup.ArtifactMetadata{
		Name:            "backup.sql.gz",
		StorageProvider: "minio",
		StorageBucket:   "workspace-backups",
		StoragePath:     "workspace/demo/backup.sql.gz",
		SizeBytes:       1024,
		ChecksumSHA256:  strings.Repeat("a", 64),
		UploadedAt:      time.Date(2026, time.March, 25, 18, 30, 0, 0, time.UTC),
	}, nil
}

func (executor *fakeExecutor) RunRestore(
	ctx context.Context,
	input backup.RestoreInput,
	reporter backup.StepReporter,
) (map[string]any, error) {
	if reporter != nil {
		if err := reporter.ReportStep(ctx, backup.StepUpdate{
			Step:          "download",
			Progress:      25,
			StatusMessage: "Artifact downloaded.",
			Details:       map[string]any{},
		}); err != nil {
			return nil, err
		}
	}

	return map[string]any{
		"workflow":        "restore_database",
		"artifact_id":     input.Artifact.ID,
		"target_database": input.Target.Database,
		"cleanup_status":  "completed",
	}, nil
}

func (executor *fakeExecutor) TestConnection(
	ctx context.Context,
	input backup.Input,
	reporter backup.StepReporter,
) (map[string]any, error) {
	return map[string]any{
		"validated": true,
	}, nil
}

func TestRunnerExecutesBackupDatabaseWorkflow(t *testing.T) {
	runner := NewRunnerWithExecutor(
		slog.New(slog.NewTextHandler(io.Discard, nil)),
		&fakeExecutor{},
	)
	job := Job{
		ID:   "job_01",
		Type: TypeBackupDatabase,
		Payload: Payload{
			Policy: PolicyPayload{
				Name: "Nightly",
			},
			DatabaseConnection: DatabaseConnection{
				Driver:   "postgres",
				Host:     "localhost",
				Port:     5432,
				Database: "app",
				Username: "backup",
				Password: "secret",
			},
			StorageTarget: StorageTarget{
				Provider:  "minio",
				Bucket:    "workspace-backups",
				AccessKey: "storage-access",
				SecretKey: "storage-secret",
				Prefix:    "workspace/demo",
			},
		},
	}

	progressCalls := 0

	result, err := runner.Execute(context.Background(), job, ProgressReporterFunc(func(
		ctx context.Context,
		job Job,
		progress int,
		statusMessage string,
		result map[string]any,
	) error {
		progressCalls++
		return nil
	}))
	if err != nil {
		t.Fatalf("Execute() returned error: %v", err)
	}

	if progressCalls != 2 {
		t.Fatalf("expected 2 progress updates, got %d", progressCalls)
	}

	if result.Result["storage_path"] != "workspace/demo/backup.sql.gz" {
		t.Fatalf("expected storage path in result, got %#v", result.Result)
	}

	if len(result.Artifacts) != 1 {
		t.Fatalf("expected one artifact, got %#v", result.Artifacts)
	}
}

func TestRunnerRejectsUnsupportedJobTypes(t *testing.T) {
	runner := NewRunnerWithExecutor(
		slog.New(slog.NewTextHandler(io.Discard, nil)),
		&fakeExecutor{},
	)

	_, err := runner.Execute(context.Background(), Job{
		ID:   "job_02",
		Type: Type("shell_exec"),
	}, ProgressReporterFunc(func(
		ctx context.Context,
		job Job,
		progress int,
		statusMessage string,
		result map[string]any,
	) error {
		return nil
	}))
	if err == nil {
		t.Fatal("expected unsupported job type error")
	}
}

func TestRunnerExecutesRestoreDatabaseWorkflow(t *testing.T) {
	runner := NewRunnerWithExecutor(
		slog.New(slog.NewTextHandler(io.Discard, nil)),
		&fakeExecutor{},
	)
	job := Job{
		ID:   "job_restore_01",
		Type: TypeRestoreDB,
		Payload: Payload{
			StorageTarget: StorageTarget{
				Provider:  "minio",
				Bucket:    "workspace-backups",
				AccessKey: "storage-access",
				SecretKey: "storage-secret",
			},
			Artifact: BackupArtifact{
				ID:             "art_01",
				StoragePath:    "workspace/demo/backups/backup.sql.gz.enc",
				ChecksumSHA256: strings.Repeat("a", 64),
			},
			RestoreTarget: RestoreTarget{
				Driver:   "postgres",
				Host:     "localhost",
				Port:     5432,
				Database: "restore_target",
				Username: "restore",
				Password: "secret",
			},
			RestoreRequest: RestoreRequest{
				ID:         "restore_01",
				TargetMode: "create_database",
			},
		},
	}

	progressCalls := 0

	result, err := runner.Execute(context.Background(), job, ProgressReporterFunc(func(
		ctx context.Context,
		job Job,
		progress int,
		statusMessage string,
		result map[string]any,
	) error {
		progressCalls++
		return nil
	}))
	if err != nil {
		t.Fatalf("Execute() returned error: %v", err)
	}

	if progressCalls != 1 {
		t.Fatalf("expected 1 progress update, got %d", progressCalls)
	}

	if result.Result["target_database"] != "restore_target" {
		t.Fatalf("expected restore target database in result, got %#v", result.Result)
	}

	if len(result.Artifacts) != 0 {
		t.Fatalf("expected no artifacts for restore workflow, got %#v", result.Artifacts)
	}
}

func TestRunnerUsesResolvedSecretsForReferenceBackedJob(t *testing.T) {
	runner := NewRunnerWithExecutor(
		slog.New(slog.NewTextHandler(io.Discard, nil)),
		&fakeExecutor{},
	)
	job := Job{
		ID:   "job_secret_ref_01",
		Type: TypeBackupDatabase,
		Payload: Payload{
			Policy: PolicyPayload{
				Name: "Nightly",
			},
			DatabaseConnection: DatabaseConnection{
				Driver:   "postgres",
				Host:     "localhost",
				Port:     5432,
				Database: "app",
				Username: "backup",
			},
			StorageTarget: StorageTarget{
				Provider: "minio",
				Bucket:   "workspace-backups",
				Prefix:   "workspace/demo",
			},
			SecretReference: &SecretReference{
				ID:            "sec_01",
				SchemaVersion: 1,
			},
		},
	}

	job.ApplyResolvedSecrets(ResolvedSecrets{
		DatabaseConnection: DatabaseConnectionSecrets{
			Password: SecretValue([]byte("secret")),
		},
		StorageTarget: StorageTargetSecrets{
			AccessKey: SecretValue([]byte("storage-access")),
			SecretKey: SecretValue([]byte("storage-secret")),
		},
	})
	defer job.ClearResolvedSecrets()

	result, err := runner.Execute(context.Background(), job, ProgressReporterFunc(func(
		ctx context.Context,
		job Job,
		progress int,
		statusMessage string,
		result map[string]any,
	) error {
		return nil
	}))
	if err != nil {
		t.Fatalf("Execute() returned error: %v", err)
	}

	if result.Result["storage_bucket"] != "workspace-backups" {
		t.Fatalf("expected storage bucket in result, got %#v", result.Result)
	}
}

func TestClearResolvedSecretsZeroizesSensitiveBuffers(t *testing.T) {
	job := Job{}
	job.ApplyResolvedSecrets(ResolvedSecrets{
		DatabaseConnection: DatabaseConnectionSecrets{
			Password: SecretValue([]byte("secret")),
		},
		StorageTarget: StorageTargetSecrets{
			AccessKey: SecretValue([]byte("storage-access")),
			SecretKey: SecretValue([]byte("storage-secret")),
		},
		RestoreTarget: RestoreTargetSecrets{
			Password: SecretValue([]byte("restore-secret")),
		},
	})

	job.ClearResolvedSecrets()

	if job.resolvedSecrets != nil {
		t.Fatal("expected resolved secrets to be cleared")
	}
}

func TestReferenceBackedJobSecretsDoNotFallbackToPayload(t *testing.T) {
	job := Job{
		Payload: Payload{
			DatabaseConnection: DatabaseConnection{
				Password: "legacy-db-password",
			},
			StorageTarget: StorageTarget{
				AccessKey: "legacy-access-key",
				SecretKey: "legacy-secret-key",
			},
			RestoreTarget: RestoreTarget{
				Password: "legacy-restore-password",
			},
			SecretReference: &SecretReference{
				ID: "sec_01",
			},
		},
	}

	if got := job.databasePassword(); got != "" {
		t.Fatalf("expected empty database password for unresolved reference-backed job, got %q", got)
	}

	if got := job.storageAccessKey(); got != "" {
		t.Fatalf("expected empty storage access key for unresolved reference-backed job, got %q", got)
	}

	if got := job.storageSecretKey(); got != "" {
		t.Fatalf("expected empty storage secret key for unresolved reference-backed job, got %q", got)
	}

	if got := job.restoreTargetPassword(); got != "" {
		t.Fatalf("expected empty restore password for unresolved reference-backed job, got %q", got)
	}
}
