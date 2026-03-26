package backup

import (
	"compress/gzip"
	"context"
	"crypto/aes"
	"crypto/cipher"
	"crypto/hmac"
	"crypto/rand"
	"crypto/sha256"
	"encoding/base64"
	"encoding/hex"
	"errors"
	"fmt"
	"io"
	"log/slog"
	"os"
	"path"
	"path/filepath"
	"strings"
	"time"

	"golang.org/x/crypto/pbkdf2"
)

const (
	encryptionMagic       = "BKPENC01"
	encryptionVersionV1   = "aes-256-ctr-hmac-sha256-v1"
	encryptionAlgorithmV1 = "aes-256-ctr"
	compressionAlgorithm  = "gzip"
)

type Executor struct {
	options  Options
	logger   *slog.Logger
	adapters map[string]Adapter
	uploader Uploader
}

func NewExecutor(options Options, logger *slog.Logger) *Executor {
	return NewExecutorWithDependencies(
		options,
		logger,
		map[string]Adapter{
			"postgres": NewPostgresAdapter(options.PGDumpBinary, options.PsqlBinary),
			"mysql":    NewMySQLAdapter(options.MySQLDumpBinary, options.MySQLBinary),
		},
		NewS3Uploader(options.HTTPTimeout),
	)
}

func NewExecutorWithDependencies(
	options Options,
	logger *slog.Logger,
	adapters map[string]Adapter,
	uploader Uploader,
) *Executor {
	return &Executor{
		options:  options,
		logger:   logger,
		adapters: adapters,
		uploader: uploader,
	}
}

func (executor *Executor) RunBackup(
	ctx context.Context,
	input Input,
	reporter StepReporter,
) (ArtifactMetadata, error) {
	adapter, err := executor.adapter(input.Database.Driver)
	if err != nil {
		return ArtifactMetadata{}, err
	}

	workDir, err := os.MkdirTemp(executor.options.BufferDir, sanitizeName(input.JobID)+"-")
	if err != nil {
		return ArtifactMetadata{}, &StepError{
			Code:      "workdir_create_failed",
			Message:   "could not create the local backup work directory",
			Retryable: true,
			Err:       err,
		}
	}

	shouldCleanup := true
	defer func() {
		if shouldCleanup {
			executor.cleanup(workDir)
		}
	}()

	rawDumpPath := filepath.Join(workDir, "dump.sql")
	compressedPath := rawDumpPath + ".gz"
	encryptedPath := rawDumpPath + ".enc"

	if err := executor.withStep(ctx, reporter, StepUpdate{
		JobID:         input.JobID,
		Step:          "connect",
		Progress:      14,
		StatusMessage: "Testing source database connectivity.",
		Details: map[string]any{
			"database_driver":  input.Database.Driver,
			"database_host":    input.Database.Host,
			"database_name":    input.Database.Database,
			"storage_provider": input.Storage.Provider,
			"storage_bucket":   input.Storage.Bucket,
		},
	}, func(stepCtx context.Context) error {
		timeoutCtx, cancel := context.WithTimeout(stepCtx, executor.options.ConnectTimeout)
		defer cancel()

		if err := adapter.TestConnection(timeoutCtx, input.Database); err != nil {
			return err
		}

		return executor.uploader.TestConnection(timeoutCtx, input.Storage)
	}); err != nil {
		return ArtifactMetadata{}, err
	}

	if err := executor.withStep(ctx, reporter, StepUpdate{
		JobID:         input.JobID,
		Step:          "dump",
		Progress:      28,
		StatusMessage: "Creating logical database dump.",
		Details: map[string]any{
			"database_driver": input.Database.Driver,
			"database_name":   input.Database.Database,
		},
	}, func(stepCtx context.Context) error {
		timeoutCtx, cancel := context.WithTimeout(stepCtx, executor.options.DumpTimeout)
		defer cancel()

		return adapter.Dump(timeoutCtx, input.Database, rawDumpPath)
	}); err != nil {
		return ArtifactMetadata{}, err
	}

	finalPath := rawDumpPath
	contentType := "application/sql"
	compressionValue := ""
	encryptionAlgorithm := ""
	encryptionVersion := ""
	artifactMetadata := map[string]any{
		"database_driver": input.Database.Driver,
		"database_name":   input.Database.Database,
		"policy_name":     input.Policy.Name,
		"job_id":          input.JobID,
	}

	if input.Policy.CompressionEnabled {
		if err := executor.withStep(ctx, reporter, StepUpdate{
			JobID:         input.JobID,
			Step:          "compress",
			Progress:      46,
			StatusMessage: "Compressing backup artifact.",
			Details: map[string]any{
				"compression_algorithm": compressionAlgorithm,
			},
		}, func(stepCtx context.Context) error {
			return executor.runLocalStep(
				stepCtx,
				executor.options.ProcessTimeout,
				"compress_timeout",
				"backup compression exceeded the configured timeout",
				func() error {
					_, err := compressFile(rawDumpPath, compressedPath)
					return err
				},
			)
		}); err != nil {
			return ArtifactMetadata{}, err
		}

		finalPath = compressedPath
		encryptedPath = compressedPath + ".enc"
		contentType = "application/gzip"
		compressionValue = compressionAlgorithm
		artifactMetadata["compression_algorithm"] = compressionAlgorithm
	} else {
		executor.logger.Info(
			"compression skipped for backup artifact",
			slog.String("job_id", input.JobID),
			slog.String("database_name", input.Database.Database),
		)
	}

	if input.Policy.EncryptionEnabled {
		if strings.TrimSpace(executor.options.EncryptionPassphrase) == "" {
			return ArtifactMetadata{}, &StepError{
				Code:      "encryption_passphrase_missing",
				Message:   "backup encryption is enabled but AGENT_ENCRYPTION_PASSPHRASE is empty",
				Retryable: false,
			}
		}

		encryptionDetails := map[string]any{}

		if err := executor.withStep(ctx, reporter, StepUpdate{
			JobID:         input.JobID,
			Step:          "encrypt",
			Progress:      62,
			StatusMessage: "Encrypting compressed backup artifact.",
			Details: map[string]any{
				"encryption_version": encryptionVersionV1,
			},
		}, func(stepCtx context.Context) error {
			var details map[string]any

			err := executor.runLocalStep(
				stepCtx,
				executor.options.ProcessTimeout,
				"encrypt_timeout",
				"backup encryption exceeded the configured timeout",
				func() error {
					var innerErr error
					details, innerErr = encryptFile(finalPath, encryptedPath, executor.options.EncryptionPassphrase)
					return innerErr
				},
			)
			if err != nil {
				return err
			}

			for key, value := range details {
				encryptionDetails[key] = value
			}

			return nil
		}); err != nil {
			return ArtifactMetadata{}, err
		}

		for key, value := range encryptionDetails {
			artifactMetadata[key] = value
		}

		finalPath = encryptedPath
		contentType = "application/octet-stream"
		encryptionAlgorithm = encryptionAlgorithmV1
		encryptionVersion = encryptionVersionV1
		artifactMetadata["encryption_algorithm"] = encryptionAlgorithmV1
		artifactMetadata["encryption_version"] = encryptionVersionV1
	} else {
		executor.logger.Info(
			"encryption skipped for backup artifact",
			slog.String("job_id", input.JobID),
			slog.String("database_name", input.Database.Database),
		)
	}

	var checksumSHA256 string
	var sizeBytes int64

	if err := executor.withStep(ctx, reporter, StepUpdate{
		JobID:         input.JobID,
		Step:          "checksum",
		Progress:      76,
		StatusMessage: "Calculating artifact checksum and final size.",
		Details:       map[string]any{},
	}, func(stepCtx context.Context) error {
		var checksum string
		var size int64

		err := executor.runLocalStep(
			stepCtx,
			executor.options.ProcessTimeout,
			"checksum_timeout",
			"checksum calculation exceeded the configured timeout",
			func() error {
				var innerErr error
				checksum, size, innerErr = checksumFile(finalPath)
				return innerErr
			},
		)
		if err != nil {
			return err
		}

		checksumSHA256 = checksum
		sizeBytes = size

		return nil
	}); err != nil {
		return ArtifactMetadata{}, err
	}

	artifactName := artifactFileName(input, compressionValue != "", encryptionVersion != "")
	objectKey := artifactObjectKey(input, artifactName)
	uploadMetadata := map[string]string{
		"backup-job-id":   input.JobID,
		"database-driver": input.Database.Driver,
		"database-name":   input.Database.Database,
		"checksum-sha256": checksumSHA256,
	}

	uploadResult := UploadResult{}

	if err := executor.withStep(ctx, reporter, StepUpdate{
		JobID:         input.JobID,
		Step:          "upload",
		Progress:      90,
		StatusMessage: "Uploading backup artifact to the workspace storage target.",
		Details: map[string]any{
			"storage_bucket": input.Storage.Bucket,
			"storage_path":   objectKey,
		},
	}, func(stepCtx context.Context) error {
		timeoutCtx, cancel := context.WithTimeout(stepCtx, executor.options.UploadTimeout)
		defer cancel()

		result, err := executor.uploader.UploadFile(
			timeoutCtx,
			input.Storage,
			finalPath,
			objectKey,
			contentType,
			uploadMetadata,
		)
		if err != nil {
			return err
		}

		uploadResult = result

		return nil
	}); err != nil {
		return ArtifactMetadata{}, err
	}

	artifactMetadata["storage_etag"] = uploadResult.StorageETag
	if uploadResult.StorageVersion != "" {
		artifactMetadata["storage_version"] = uploadResult.StorageVersion
	}
	artifactMetadata["content_type"] = uploadResult.ContentType

	if err := executor.cleanupWithStep(
		ctx,
		reporter,
		input.JobID,
		"cleanup",
		98,
		"Cleaning temporary backup files from the agent.",
		workDir,
		executor.options.ProcessTimeout,
	); err != nil {
		artifactMetadata["cleanup_status"] = "warning"
		artifactMetadata["cleanup_error"] = err.Error()

		executor.logger.Warn(
			"backup pipeline cleanup completed with warning",
			slog.String("job_id", input.JobID),
			slog.String("work_dir", workDir),
			slog.Any("error", err),
		)
	} else {
		artifactMetadata["cleanup_status"] = "completed"
	}

	shouldCleanup = false

	executor.logger.Info(
		"backup pipeline completed",
		slog.String("job_id", input.JobID),
		slog.String("database_driver", input.Database.Driver),
		slog.String("storage_bucket", uploadResult.Bucket),
		slog.String("storage_path", uploadResult.Path),
		slog.String("checksum_sha256", checksumSHA256),
		slog.Int64("size_bytes", sizeBytes),
	)

	return ArtifactMetadata{
		Name:                 artifactName,
		StorageProvider:      uploadResult.Provider,
		StorageBucket:        uploadResult.Bucket,
		StorageRegion:        uploadResult.Region,
		StorageEndpoint:      uploadResult.Endpoint,
		StoragePath:          uploadResult.Path,
		SizeBytes:            sizeBytes,
		ChecksumSHA256:       checksumSHA256,
		CompressionAlgorithm: compressionValue,
		EncryptionAlgorithm:  encryptionAlgorithm,
		EncryptionVersion:    encryptionVersion,
		UploadedAt:           uploadResult.UploadedAt,
		Metadata:             artifactMetadata,
	}, nil
}

func (executor *Executor) TestConnection(
	ctx context.Context,
	input Input,
	reporter StepReporter,
) (map[string]any, error) {
	adapter, err := executor.adapter(input.Database.Driver)
	if err != nil {
		return nil, err
	}

	if err := executor.withStep(ctx, reporter, StepUpdate{
		JobID:         input.JobID,
		Step:          "connect",
		Progress:      35,
		StatusMessage: "Validating source database connectivity.",
		Details: map[string]any{
			"database_driver": input.Database.Driver,
			"database_host":   input.Database.Host,
			"database_name":   input.Database.Database,
		},
	}, func(stepCtx context.Context) error {
		timeoutCtx, cancel := context.WithTimeout(stepCtx, executor.options.ConnectTimeout)
		defer cancel()

		return adapter.TestConnection(timeoutCtx, input.Database)
	}); err != nil {
		return nil, err
	}

	if err := executor.withStep(ctx, reporter, StepUpdate{
		JobID:         input.JobID,
		Step:          "storage",
		Progress:      80,
		StatusMessage: "Validating workspace storage target access.",
		Details: map[string]any{
			"storage_provider": input.Storage.Provider,
			"storage_bucket":   input.Storage.Bucket,
		},
	}, func(stepCtx context.Context) error {
		timeoutCtx, cancel := context.WithTimeout(stepCtx, executor.options.UploadTimeout)
		defer cancel()

		return executor.uploader.TestConnection(timeoutCtx, input.Storage)
	}); err != nil {
		return nil, err
	}

	result := map[string]any{
		"database_driver":  input.Database.Driver,
		"database_host":    input.Database.Host,
		"database_name":    input.Database.Database,
		"storage_provider": input.Storage.Provider,
		"storage_bucket":   input.Storage.Bucket,
		"validated_at":     time.Now().UTC().Format(time.RFC3339),
	}

	executor.logger.Info(
		"connection test completed",
		slog.String("job_id", input.JobID),
		slog.String("database_driver", input.Database.Driver),
		slog.String("storage_bucket", input.Storage.Bucket),
	)

	return result, nil
}

func (executor *Executor) withStep(
	ctx context.Context,
	reporter StepReporter,
	update StepUpdate,
	callback func(stepCtx context.Context) error,
) error {
	executor.logger.Info(
		"workflow step started",
		slog.String("job_id", update.JobID),
		slog.String("step", update.Step),
		slog.String("status_message", update.StatusMessage),
		slog.Any("details", update.Details),
	)

	if err := callback(ctx); err != nil {
		executor.logger.Error(
			"workflow step failed",
			slog.String("job_id", update.JobID),
			slog.String("step", update.Step),
			slog.String("status_message", update.StatusMessage),
			slog.Any("error", err),
		)

		return err
	}

	executor.logger.Info(
		"workflow step completed",
		slog.String("job_id", update.JobID),
		slog.String("step", update.Step),
		slog.Int("progress", update.Progress),
		slog.Any("details", update.Details),
	)

	if reporter == nil {
		return nil
	}

	return reporter.ReportStep(ctx, update)
}

func (executor *Executor) cleanup(workDir string) {
	if err := os.RemoveAll(workDir); err != nil {
		executor.logger.Warn(
			"failed to clean temporary workflow work directory",
			slog.String("work_dir", workDir),
			slog.Any("error", err),
		)

		return
	}

	executor.logger.Info(
		"temporary workflow work directory cleaned",
		slog.String("work_dir", workDir),
	)
}

func (executor *Executor) cleanupWithStep(
	ctx context.Context,
	reporter StepReporter,
	jobID string,
	step string,
	progress int,
	statusMessage string,
	workDir string,
	timeout time.Duration,
) error {
	update := StepUpdate{
		JobID:         jobID,
		Step:          step,
		Progress:      progress,
		StatusMessage: statusMessage,
		Details: map[string]any{
			"work_dir": workDir,
		},
	}

	executor.logger.Info(
		"workflow step started",
		slog.String("job_id", update.JobID),
		slog.String("step", update.Step),
		slog.String("status_message", update.StatusMessage),
		slog.Any("details", update.Details),
	)

	if err := executor.runLocalStep(
		ctx,
		timeout,
		"cleanup_timeout",
		"temporary file cleanup exceeded the configured timeout",
		func() error {
			return os.RemoveAll(workDir)
		},
	); err != nil {
		return err
	}

	executor.logger.Info(
		"workflow step completed",
		slog.String("job_id", update.JobID),
		slog.String("step", update.Step),
		slog.Int("progress", update.Progress),
		slog.Any("details", update.Details),
	)

	if reporter == nil {
		return nil
	}

	return reporter.ReportStep(ctx, update)
}

func (executor *Executor) runLocalStep(
	ctx context.Context,
	timeout time.Duration,
	code string,
	message string,
	callback func() error,
) error {
	if timeout <= 0 {
		return callback()
	}

	stepCtx, cancel := context.WithTimeout(ctx, timeout)
	defer cancel()

	result := make(chan error, 1)

	go func() {
		result <- callback()
	}()

	select {
	case <-stepCtx.Done():
		return &StepError{
			Code:      code,
			Message:   message,
			Retryable: true,
			Err:       stepCtx.Err(),
		}
	case err := <-result:
		return err
	}
}

func (executor *Executor) adapter(driver string) (Adapter, error) {
	adapter, ok := executor.adapters[strings.ToLower(strings.TrimSpace(driver))]
	if !ok {
		return nil, &StepError{
			Code:      "unsupported_database_driver",
			Message:   fmt.Sprintf("database driver %q is not supported", driver),
			Retryable: false,
		}
	}

	return adapter, nil
}

func compressFile(sourcePath string, destinationPath string) (int64, error) {
	sourceFile, err := os.Open(sourcePath)
	if err != nil {
		return 0, &StepError{
			Code:      "compress_source_open_failed",
			Message:   "could not open the raw dump for compression",
			Retryable: true,
			Err:       err,
		}
	}
	defer sourceFile.Close()

	destinationFile, err := os.OpenFile(destinationPath, os.O_CREATE|os.O_WRONLY|os.O_TRUNC, 0o600)
	if err != nil {
		return 0, &StepError{
			Code:      "compress_destination_open_failed",
			Message:   "could not create the compressed artifact file",
			Retryable: true,
			Err:       err,
		}
	}
	defer destinationFile.Close()

	gzipWriter, err := gzip.NewWriterLevel(destinationFile, gzip.DefaultCompression)
	if err != nil {
		return 0, &StepError{
			Code:      "compress_writer_failed",
			Message:   "could not initialize gzip writer",
			Retryable: true,
			Err:       err,
		}
	}

	written, err := io.Copy(gzipWriter, sourceFile)
	if closeErr := gzipWriter.Close(); closeErr != nil && err == nil {
		err = closeErr
	}

	if err != nil {
		return 0, &StepError{
			Code:      "compress_copy_failed",
			Message:   "could not compress the dump artifact",
			Retryable: true,
			Err:       err,
		}
	}

	return written, nil
}

func encryptFile(sourcePath string, destinationPath string, passphrase string) (map[string]any, error) {
	sourceFile, err := os.Open(sourcePath)
	if err != nil {
		return nil, &StepError{
			Code:      "encrypt_source_open_failed",
			Message:   "could not open the compressed artifact for encryption",
			Retryable: true,
			Err:       err,
		}
	}
	defer sourceFile.Close()

	destinationFile, err := os.OpenFile(destinationPath, os.O_CREATE|os.O_WRONLY|os.O_TRUNC, 0o600)
	if err != nil {
		return nil, &StepError{
			Code:      "encrypt_destination_open_failed",
			Message:   "could not create the encrypted artifact file",
			Retryable: true,
			Err:       err,
		}
	}
	defer destinationFile.Close()

	salt := make([]byte, 16)
	iv := make([]byte, aes.BlockSize)

	if _, err := rand.Read(salt); err != nil {
		return nil, &StepError{
			Code:      "encrypt_salt_failed",
			Message:   "could not generate encryption salt",
			Retryable: true,
			Err:       err,
		}
	}

	if _, err := rand.Read(iv); err != nil {
		return nil, &StepError{
			Code:      "encrypt_iv_failed",
			Message:   "could not generate encryption initialization vector",
			Retryable: true,
			Err:       err,
		}
	}

	keyMaterial := pbkdf2.Key([]byte(passphrase), salt, 120000, 64, sha256.New)
	encryptionKey := keyMaterial[:32]
	macKey := keyMaterial[32:]

	block, err := aes.NewCipher(encryptionKey)
	if err != nil {
		return nil, &StepError{
			Code:      "encrypt_cipher_failed",
			Message:   "could not initialize AES encryption",
			Retryable: true,
			Err:       err,
		}
	}

	header := append([]byte(encryptionMagic), salt...)
	header = append(header, iv...)

	if _, err := destinationFile.Write(header); err != nil {
		return nil, &StepError{
			Code:      "encrypt_header_write_failed",
			Message:   "could not write encrypted artifact header",
			Retryable: true,
			Err:       err,
		}
	}

	mac := hmac.New(sha256.New, macKey)
	if _, err := mac.Write(header); err != nil {
		return nil, &StepError{
			Code:      "encrypt_hmac_init_failed",
			Message:   "could not initialize encrypted artifact integrity state",
			Retryable: true,
			Err:       err,
		}
	}

	stream := cipher.NewCTR(block, iv)
	buffer := make([]byte, 64*1024)

	for {
		readBytes, readErr := sourceFile.Read(buffer)
		if readBytes > 0 {
			chunk := append([]byte(nil), buffer[:readBytes]...)
			stream.XORKeyStream(chunk, chunk)

			if _, err := destinationFile.Write(chunk); err != nil {
				return nil, &StepError{
					Code:      "encrypt_write_failed",
					Message:   "could not write encrypted artifact data",
					Retryable: true,
					Err:       err,
				}
			}

			if _, err := mac.Write(chunk); err != nil {
				return nil, &StepError{
					Code:      "encrypt_hmac_write_failed",
					Message:   "could not update encrypted artifact integrity data",
					Retryable: true,
					Err:       err,
				}
			}
		}

		if errors.Is(readErr, io.EOF) {
			break
		}

		if readErr != nil {
			return nil, &StepError{
				Code:      "encrypt_read_failed",
				Message:   "could not read compressed artifact data for encryption",
				Retryable: true,
				Err:       readErr,
			}
		}
	}

	if _, err := destinationFile.Write(mac.Sum(nil)); err != nil {
		return nil, &StepError{
			Code:      "encrypt_mac_write_failed",
			Message:   "could not finalize encrypted artifact integrity data",
			Retryable: true,
			Err:       err,
		}
	}

	return map[string]any{
		"encryption_format":      "backup-agent-encrypted",
		"encryption_header":      encryptionMagic,
		"encryption_salt_base64": base64.StdEncoding.EncodeToString(salt),
		"encryption_iv_base64":   base64.StdEncoding.EncodeToString(iv),
		"encryption_mac":         "hmac-sha256-appended",
		"encryption_pbkdf2": map[string]any{
			"iterations": 120000,
			"digest":     "sha256",
		},
	}, nil
}

func checksumFile(path string) (string, int64, error) {
	file, err := os.Open(path)
	if err != nil {
		return "", 0, &StepError{
			Code:      "checksum_open_failed",
			Message:   "could not open the final artifact for checksum calculation",
			Retryable: true,
			Err:       err,
		}
	}
	defer file.Close()

	hasher := sha256.New()
	size, err := io.Copy(hasher, file)
	if err != nil {
		return "", 0, &StepError{
			Code:      "checksum_copy_failed",
			Message:   "could not calculate the final artifact checksum",
			Retryable: true,
			Err:       err,
		}
	}

	return hex.EncodeToString(hasher.Sum(nil)), size, nil
}

func artifactFileName(input Input, compressed bool, encrypted bool) string {
	base := fmt.Sprintf(
		"%s-%s-%s-%s.sql",
		sanitizeName(input.Policy.Name),
		sanitizeName(input.Database.Database),
		sanitizeName(input.Database.Driver),
		sanitizeName(input.JobID),
	)

	if compressed {
		base += ".gz"
	}

	if encrypted {
		base += ".enc"
	}

	return base
}

func artifactObjectKey(input Input, artifactName string) string {
	datePrefix := time.Now().UTC().Format("2006/01/02")
	prefix := strings.Trim(strings.TrimSpace(input.Storage.Prefix), "/")

	if prefix == "" {
		return path.Join("backups", datePrefix, artifactName)
	}

	return path.Join(prefix, "backups", datePrefix, artifactName)
}

func sanitizeName(value string) string {
	normalized := strings.ToLower(strings.TrimSpace(value))
	if normalized == "" {
		return "artifact"
	}

	builder := strings.Builder{}

	for _, character := range normalized {
		switch {
		case character >= 'a' && character <= 'z':
			builder.WriteRune(character)
		case character >= '0' && character <= '9':
			builder.WriteRune(character)
		default:
			builder.WriteByte('-')
		}
	}

	sanitized := strings.Trim(builder.String(), "-")
	if sanitized == "" {
		return "artifact"
	}

	return sanitized
}

func stderrString(prefix string, stderr string) string {
	trimmed := strings.TrimSpace(stderr)
	if trimmed == "" {
		return prefix
	}

	if len(trimmed) > 240 {
		trimmed = trimmed[:240]
	}

	return fmt.Sprintf("%s: %s", prefix, trimmed)
}
