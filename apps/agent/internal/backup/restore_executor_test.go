package backup

import (
	"context"
	"io"
	"log/slog"
	"os"
	"path/filepath"
	"testing"
	"time"
)

func TestExecutorRunRestoreDownloadsDecryptsDecompressesAndRestores(t *testing.T) {
	logger := slog.New(slog.NewTextHandler(io.Discard, nil))
	adapter := &fakeAdapter{driver: "postgres"}
	uploader := &fakeUploader{}
	workDir := t.TempDir()

	rawPath := filepath.Join(workDir, "source.sql")
	compressedPath := rawPath + ".gz"
	encryptedPath := compressedPath + ".enc"

	if err := os.WriteFile(rawPath, []byte("create table widgets(id int);\n"), 0o600); err != nil {
		t.Fatalf("WriteFile() returned error: %v", err)
	}

	if _, err := compressFile(rawPath, compressedPath); err != nil {
		t.Fatalf("compressFile() returned error: %v", err)
	}

	if _, err := encryptFile(compressedPath, encryptedPath, "restore-secret"); err != nil {
		t.Fatalf("encryptFile() returned error: %v", err)
	}

	checksum, size, err := checksumFile(encryptedPath)
	if err != nil {
		t.Fatalf("checksumFile() returned error: %v", err)
	}

	body, err := os.ReadFile(encryptedPath)
	if err != nil {
		t.Fatalf("ReadFile() returned error: %v", err)
	}
	uploader.downloadBody = body

	executor := NewExecutorWithDependencies(
		Options{
			BufferDir:              t.TempDir(),
			HTTPTimeout:            5 * time.Second,
			RestoreConnectTimeout:  5 * time.Second,
			RestoreDownloadTimeout: 5 * time.Second,
			RestoreProcessTimeout:  5 * time.Second,
			RestoreExecuteTimeout:  5 * time.Second,
			EncryptionPassphrase:   "restore-secret",
		},
		logger,
		map[string]Adapter{
			"postgres": adapter,
		},
		uploader,
	)

	result, err := executor.RunRestore(context.Background(), RestoreInput{
		JobID: "restore-001",
		Artifact: ArtifactSource{
			ID:                   "art_01",
			Name:                 "backup.sql.gz.enc",
			StorageProvider:      "minio",
			StorageBucket:        "workspace-backups",
			StoragePath:          "workspace/demo/backups/backup.sql.gz.enc",
			SizeBytes:            size,
			ChecksumSHA256:       checksum,
			CompressionAlgorithm: compressionAlgorithm,
			EncryptionAlgorithm:  encryptionAlgorithmV1,
			EncryptionVersion:    encryptionVersionV1,
		},
		Storage: StorageTarget{
			Provider:  "minio",
			Bucket:    "workspace-backups",
			Endpoint:  "https://minio.example.internal",
			AccessKey: "access",
			SecretKey: "secret",
		},
		Target: RestoreTarget{
			ID:                  "rt_01",
			Name:                "Staging refresh",
			Driver:              "postgres",
			Host:                "postgres.internal",
			Port:                5432,
			MaintenanceDatabase: "postgres",
			Database:            "restore_target",
			Username:            "restore",
			Password:            "secret",
		},
	}, StepReporterFunc(func(ctx context.Context, update StepUpdate) error {
		return nil
	}))
	if err != nil {
		t.Fatalf("RunRestore() returned error: %v", err)
	}

	if adapter.restoreDatabase != "restore_target" {
		t.Fatalf("expected restore target database to be used, got %q", adapter.restoreDatabase)
	}

	if adapter.prepareTargetRuns != 1 {
		t.Fatalf("expected restore target preparation to run once, got %d", adapter.prepareTargetRuns)
	}

	if adapter.restoreTestCalls != 1 {
		t.Fatalf("expected restore connection test to run once, got %d", adapter.restoreTestCalls)
	}

	if uploader.downloadSource != "workspace/demo/backups/backup.sql.gz.enc" {
		t.Fatalf("expected restore artifact to be downloaded from storage path, got %q", uploader.downloadSource)
	}

	if result["target_database"] != "restore_target" {
		t.Fatalf("expected target_database in result, got %#v", result["target_database"])
	}

	if result["cleanup_status"] != "completed" {
		t.Fatalf("expected cleanup_status completed, got %#v", result["cleanup_status"])
	}

	if filepath.Ext(adapter.restorePath) != ".sql" {
		t.Fatalf("expected restore to use decompressed sql input, got %q", adapter.restorePath)
	}

	if _, err := os.Stat(filepath.Dir(adapter.restorePath)); !os.IsNotExist(err) {
		t.Fatalf("expected temporary restore work directory to be cleaned, stat err = %v", err)
	}
}
