package backup

import (
	"context"
	"io"
	"log/slog"
	"os"
	"path/filepath"
	"strings"
	"testing"
	"time"
)

type fakeAdapter struct {
	driver            string
	restorePath       string
	restoreDatabase   string
	preparedDatabase  string
	restoreTestCalls  int
	prepareTargetRuns int
}

func (adapter *fakeAdapter) Driver() string {
	return adapter.driver
}

func (adapter *fakeAdapter) TestConnection(ctx context.Context, target DatabaseTarget) error {
	return nil
}

func (adapter *fakeAdapter) Dump(ctx context.Context, target DatabaseTarget, destinationPath string) error {
	return os.WriteFile(destinationPath, []byte("create table widgets(id int);"), 0o600)
}

func (adapter *fakeAdapter) TestRestoreConnection(ctx context.Context, target RestoreTarget) error {
	adapter.restoreTestCalls++
	return nil
}

func (adapter *fakeAdapter) PrepareRestoreTarget(ctx context.Context, target RestoreTarget) error {
	adapter.preparedDatabase = target.Database
	adapter.prepareTargetRuns++
	return nil
}

func (adapter *fakeAdapter) Restore(ctx context.Context, target RestoreTarget, sourcePath string) error {
	adapter.restorePath = sourcePath
	adapter.restoreDatabase = target.Database
	return nil
}

type fakeUploader struct {
	lastSourcePath string
	lastObjectKey  string
	testCalls      int
	downloadSource string
	downloadPath   string
	downloadBody   []byte
}

func (uploader *fakeUploader) TestConnection(ctx context.Context, target StorageTarget) error {
	uploader.testCalls++
	return nil
}

func (uploader *fakeUploader) UploadFile(
	ctx context.Context,
	target StorageTarget,
	sourcePath string,
	objectKey string,
	contentType string,
	metadata map[string]string,
) (UploadResult, error) {
	uploader.lastSourcePath = sourcePath
	uploader.lastObjectKey = objectKey

	return UploadResult{
		Provider:    target.Provider,
		Bucket:      target.Bucket,
		Path:        objectKey,
		Region:      "eu-central-1",
		Endpoint:    target.Endpoint,
		ContentType: contentType,
		UploadedAt:  time.Now().UTC(),
		StorageETag: "etag-123",
	}, nil
}

func (uploader *fakeUploader) DownloadFile(
	ctx context.Context,
	target StorageTarget,
	objectKey string,
	destinationPath string,
) (DownloadResult, error) {
	uploader.downloadSource = objectKey
	uploader.downloadPath = destinationPath

	body := uploader.downloadBody
	if len(body) == 0 {
		body = []byte("downloaded artifact")
	}

	if err := os.WriteFile(destinationPath, body, 0o600); err != nil {
		return DownloadResult{}, err
	}

	return DownloadResult{
		Provider:     target.Provider,
		Bucket:       target.Bucket,
		Path:         objectKey,
		Region:       "eu-central-1",
		Endpoint:     target.Endpoint,
		DownloadedAt: time.Now().UTC(),
		StorageETag:  "etag-download-123",
		SizeBytes:    int64(len(body)),
	}, nil
}

func TestExecutorRunBackupProducesArtifactMetadata(t *testing.T) {
	logger := slog.New(slog.NewTextHandler(io.Discard, nil))
	uploader := &fakeUploader{}
	executor := NewExecutorWithDependencies(
		Options{
			BufferDir:            t.TempDir(),
			HTTPTimeout:          5 * time.Second,
			ConnectTimeout:       5 * time.Second,
			DumpTimeout:          5 * time.Second,
			ProcessTimeout:       5 * time.Second,
			UploadTimeout:        5 * time.Second,
			EncryptionPassphrase: "super-secret-passphrase",
		},
		logger,
		map[string]Adapter{
			"postgres": &fakeAdapter{driver: "postgres"},
		},
		uploader,
	)

	artifact, err := executor.RunBackup(context.Background(), Input{
		JobID: "job-001",
		Policy: PolicyOptions{
			Name:               "Nightly Backup",
			CompressionEnabled: true,
			EncryptionEnabled:  true,
		},
		Database: DatabaseTarget{
			Driver:   "postgres",
			Host:     "localhost",
			Port:     5432,
			Database: "backup_app",
			Username: "backup",
			Password: "secret",
		},
		Storage: StorageTarget{
			Provider:  "minio",
			Bucket:    "workspace-backups",
			Endpoint:  "https://minio.example.internal",
			AccessKey: "access",
			SecretKey: "secret",
			Prefix:    "workspace/demo",
		},
	}, StepReporterFunc(func(ctx context.Context, update StepUpdate) error {
		return nil
	}))
	if err != nil {
		t.Fatalf("RunBackup() returned error: %v", err)
	}

	if artifact.SizeBytes <= 0 {
		t.Fatalf("expected artifact size, got %d", artifact.SizeBytes)
	}

	if artifact.ChecksumSHA256 == "" {
		t.Fatal("expected checksum to be populated")
	}

	if artifact.CompressionAlgorithm != compressionAlgorithm {
		t.Fatalf("expected compression algorithm %q, got %q", compressionAlgorithm, artifact.CompressionAlgorithm)
	}

	if artifact.EncryptionVersion != encryptionVersionV1 {
		t.Fatalf("expected encryption version %q, got %q", encryptionVersionV1, artifact.EncryptionVersion)
	}

	if artifact.Metadata["cleanup_status"] != "completed" {
		t.Fatalf("expected cleanup status to be completed, got %#v", artifact.Metadata["cleanup_status"])
	}

	if !strings.Contains(artifact.StoragePath, "workspace/demo/backups/") {
		t.Fatalf("expected artifact storage path to include workspace prefix, got %q", artifact.StoragePath)
	}

	if filepath.Ext(uploader.lastSourcePath) != ".enc" {
		t.Fatalf("expected encrypted upload artifact, got %q", uploader.lastSourcePath)
	}

	if uploader.testCalls != 1 {
		t.Fatalf("expected storage test connection to run once, got %d", uploader.testCalls)
	}

	if _, err := os.Stat(filepath.Dir(uploader.lastSourcePath)); !os.IsNotExist(err) {
		t.Fatalf("expected temporary work directory to be cleaned, stat err = %v", err)
	}
}

func TestExecutorRequiresPassphraseForEncryptedBackups(t *testing.T) {
	logger := slog.New(slog.NewTextHandler(io.Discard, nil))
	executor := NewExecutorWithDependencies(
		Options{
			BufferDir:      t.TempDir(),
			HTTPTimeout:    5 * time.Second,
			ConnectTimeout: 5 * time.Second,
			DumpTimeout:    5 * time.Second,
			ProcessTimeout: 5 * time.Second,
			UploadTimeout:  5 * time.Second,
		},
		logger,
		map[string]Adapter{
			"postgres": &fakeAdapter{driver: "postgres"},
		},
		&fakeUploader{},
	)

	_, err := executor.RunBackup(context.Background(), Input{
		JobID: "job-002",
		Policy: PolicyOptions{
			Name:               "Encrypted Backup",
			CompressionEnabled: true,
			EncryptionEnabled:  true,
		},
		Database: DatabaseTarget{
			Driver:   "postgres",
			Host:     "localhost",
			Port:     5432,
			Database: "backup_app",
			Username: "backup",
			Password: "secret",
		},
		Storage: StorageTarget{
			Provider:  "s3",
			Bucket:    "workspace-backups",
			AccessKey: "access",
			SecretKey: "secret",
		},
	}, nil)
	if err == nil {
		t.Fatal("expected encryption passphrase error")
	}
}
