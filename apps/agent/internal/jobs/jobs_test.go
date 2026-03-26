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
