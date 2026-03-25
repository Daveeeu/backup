package jobs

import (
	"context"
	"io"
	"log/slog"
	"testing"
)

func TestRunnerExecutesBackupDatabaseWorkflow(t *testing.T) {
	runner := NewRunner(t.TempDir(), slog.New(slog.NewTextHandler(io.Discard, nil)))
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

	if result.Result["mode"] != "foundation_placeholder" {
		t.Fatalf("expected foundation placeholder mode, got %#v", result.Result["mode"])
	}

	if result.Result["artifact_key"] == "" {
		t.Fatalf("expected artifact_key in result, got %#v", result.Result)
	}
}

func TestRunnerRejectsUnsupportedJobTypes(t *testing.T) {
	runner := NewRunner(t.TempDir(), slog.New(slog.NewTextHandler(io.Discard, nil)))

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
