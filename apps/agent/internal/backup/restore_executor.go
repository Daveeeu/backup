package backup

import (
	"compress/gzip"
	"context"
	"crypto/aes"
	"crypto/cipher"
	"crypto/hmac"
	"crypto/sha256"
	"fmt"
	"io"
	"log/slog"
	"os"
	"path/filepath"
	"strings"
	"time"

	"golang.org/x/crypto/pbkdf2"
)

func (executor *Executor) RunRestore(
	ctx context.Context,
	input RestoreInput,
	reporter StepReporter,
) (map[string]any, error) {
	adapter, err := executor.adapter(input.Target.Driver)
	if err != nil {
		return nil, err
	}

	workDir, err := os.MkdirTemp(executor.options.BufferDir, sanitizeName(input.JobID)+"-")
	if err != nil {
		return nil, &StepError{
			Code:      "restore_workdir_create_failed",
			Message:   "could not create the local restore work directory",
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

	downloadedPath := filepath.Join(workDir, "artifact.bin")
	decryptedPath := filepath.Join(workDir, "artifact.dec")
	decompressedPath := filepath.Join(workDir, "restore.sql")

	result := map[string]any{
		"workflow":              "restore_database",
		"restore_job_id":        input.JobID,
		"artifact_id":           input.Artifact.ID,
		"artifact_name":         input.Artifact.Name,
		"artifact_storage_path": input.Artifact.StoragePath,
		"target_driver":         input.Target.Driver,
		"target_host":           input.Target.Host,
		"target_database":       input.Target.Database,
		"target_mode":           "create_database",
		"overwrite_existing":    input.Target.OverwriteExisting,
	}

	if err := executor.withStep(ctx, reporter, StepUpdate{
		JobID:         input.JobID,
		Step:          "connect",
		Progress:      12,
		StatusMessage: "Validating restore target connectivity and storage access.",
		Details: map[string]any{
			"target_driver":   input.Target.Driver,
			"target_host":     input.Target.Host,
			"target_database": input.Target.Database,
			"storage_bucket":  input.Storage.Bucket,
			"artifact_path":   input.Artifact.StoragePath,
		},
	}, func(stepCtx context.Context) error {
		timeoutCtx, cancel := context.WithTimeout(stepCtx, executor.options.RestoreConnectTimeout)
		defer cancel()

		if err := adapter.TestRestoreConnection(timeoutCtx, input.Target); err != nil {
			return err
		}

		return executor.uploader.TestConnection(timeoutCtx, input.Storage)
	}); err != nil {
		return nil, err
	}

	downloadResult := DownloadResult{}

	if err := executor.withStep(ctx, reporter, StepUpdate{
		JobID:         input.JobID,
		Step:          "download",
		Progress:      26,
		StatusMessage: "Downloading backup artifact from workspace storage.",
		Details: map[string]any{
			"storage_bucket": input.Storage.Bucket,
			"artifact_path":  input.Artifact.StoragePath,
		},
	}, func(stepCtx context.Context) error {
		timeoutCtx, cancel := context.WithTimeout(stepCtx, executor.options.RestoreDownloadTimeout)
		defer cancel()

		result, err := executor.uploader.DownloadFile(
			timeoutCtx,
			input.Storage,
			input.Artifact.StoragePath,
			downloadedPath,
		)
		if err != nil {
			return err
		}

		downloadResult = result

		return nil
	}); err != nil {
		return nil, err
	}

	result["downloaded_size_bytes"] = downloadResult.SizeBytes
	result["storage_etag"] = downloadResult.StorageETag

	if err := executor.withStep(ctx, reporter, StepUpdate{
		JobID:         input.JobID,
		Step:          "integrity",
		Progress:      40,
		StatusMessage: "Verifying restore artifact checksum and size.",
		Details: map[string]any{
			"checksum_sha256": input.Artifact.ChecksumSHA256,
		},
	}, func(stepCtx context.Context) error {
		return executor.runLocalStep(
			stepCtx,
			executor.options.RestoreProcessTimeout,
			"restore_integrity_timeout",
			"restore artifact integrity verification exceeded the configured timeout",
			func() error {
				checksum, size, err := checksumFile(downloadedPath)
				if err != nil {
					return err
				}

				if !strings.EqualFold(checksum, input.Artifact.ChecksumSHA256) {
					return &StepError{
						Code:      "restore_checksum_mismatch",
						Message:   "the downloaded restore artifact checksum does not match the control plane metadata",
						Retryable: false,
					}
				}

				if input.Artifact.SizeBytes > 0 && size != input.Artifact.SizeBytes {
					return &StepError{
						Code:      "restore_size_mismatch",
						Message:   "the downloaded restore artifact size does not match the control plane metadata",
						Retryable: false,
					}
				}

				result["verified_checksum_sha256"] = checksum
				result["verified_size_bytes"] = size

				return nil
			},
		)
	}); err != nil {
		return nil, err
	}

	finalPath := downloadedPath

	if input.Artifact.EncryptionVersion != "" {
		if strings.TrimSpace(executor.options.EncryptionPassphrase) == "" {
			return nil, &StepError{
				Code:      "restore_encryption_passphrase_missing",
				Message:   "restore artifact is encrypted but AGENT_ENCRYPTION_PASSPHRASE is empty",
				Retryable: false,
			}
		}

		if input.Artifact.EncryptionVersion != encryptionVersionV1 {
			return nil, &StepError{
				Code:      "restore_encryption_version_unsupported",
				Message:   fmt.Sprintf("restore artifact encryption version %q is not supported", input.Artifact.EncryptionVersion),
				Retryable: false,
			}
		}

		if err := executor.withStep(ctx, reporter, StepUpdate{
			JobID:         input.JobID,
			Step:          "decrypt",
			Progress:      54,
			StatusMessage: "Decrypting backup artifact before restore.",
			Details: map[string]any{
				"encryption_version": input.Artifact.EncryptionVersion,
			},
		}, func(stepCtx context.Context) error {
			return executor.runLocalStep(
				stepCtx,
				executor.options.RestoreProcessTimeout,
				"restore_decrypt_timeout",
				"restore artifact decryption exceeded the configured timeout",
				func() error {
					return decryptFile(finalPath, decryptedPath, executor.options.EncryptionPassphrase)
				},
			)
		}); err != nil {
			return nil, err
		}

		finalPath = decryptedPath
		result["decryption_version"] = input.Artifact.EncryptionVersion
		result["decryption_algorithm"] = input.Artifact.EncryptionAlgorithm
	} else {
		executor.logger.Info(
			"restore decryption skipped for artifact",
			slog.String("job_id", input.JobID),
			slog.String("artifact_name", input.Artifact.Name),
		)
	}

	if input.Artifact.CompressionAlgorithm != "" {
		if input.Artifact.CompressionAlgorithm != compressionAlgorithm {
			return nil, &StepError{
				Code:      "restore_compression_unsupported",
				Message:   fmt.Sprintf("restore artifact compression algorithm %q is not supported", input.Artifact.CompressionAlgorithm),
				Retryable: false,
			}
		}

		if err := executor.withStep(ctx, reporter, StepUpdate{
			JobID:         input.JobID,
			Step:          "decompress",
			Progress:      66,
			StatusMessage: "Decompressing backup artifact for restore execution.",
			Details: map[string]any{
				"compression_algorithm": input.Artifact.CompressionAlgorithm,
			},
		}, func(stepCtx context.Context) error {
			return executor.runLocalStep(
				stepCtx,
				executor.options.RestoreProcessTimeout,
				"restore_decompress_timeout",
				"restore artifact decompression exceeded the configured timeout",
				func() error {
					return decompressFile(finalPath, decompressedPath)
				},
			)
		}); err != nil {
			return nil, err
		}

		finalPath = decompressedPath
		result["compression_algorithm"] = input.Artifact.CompressionAlgorithm
	} else {
		executor.logger.Info(
			"restore decompression skipped for artifact",
			slog.String("job_id", input.JobID),
			slog.String("artifact_name", input.Artifact.Name),
		)
	}

	if err := executor.withStep(ctx, reporter, StepUpdate{
		JobID:         input.JobID,
		Step:          "prepare_target",
		Progress:      78,
		StatusMessage: "Preparing a fresh restore database target.",
		Details: map[string]any{
			"target_driver":   input.Target.Driver,
			"target_database": input.Target.Database,
		},
	}, func(stepCtx context.Context) error {
		timeoutCtx, cancel := context.WithTimeout(stepCtx, executor.options.RestoreExecuteTimeout)
		defer cancel()

		return adapter.PrepareRestoreTarget(timeoutCtx, input.Target)
	}); err != nil {
		return nil, err
	}

	if err := executor.withStep(ctx, reporter, StepUpdate{
		JobID:         input.JobID,
		Step:          "restore",
		Progress:      92,
		StatusMessage: "Restoring artifact into the fresh database target.",
		Details: map[string]any{
			"target_driver":   input.Target.Driver,
			"target_database": input.Target.Database,
		},
	}, func(stepCtx context.Context) error {
		timeoutCtx, cancel := context.WithTimeout(stepCtx, executor.options.RestoreExecuteTimeout)
		defer cancel()

		return adapter.Restore(timeoutCtx, input.Target, finalPath)
	}); err != nil {
		return nil, err
	}

	if err := executor.cleanupWithStep(
		ctx,
		reporter,
		input.JobID,
		"cleanup",
		98,
		"Cleaning temporary restore files from the agent.",
		workDir,
		executor.options.RestoreProcessTimeout,
	); err != nil {
		result["cleanup_status"] = "warning"
		result["cleanup_error"] = err.Error()
	} else {
		result["cleanup_status"] = "completed"
	}

	shouldCleanup = false
	result["restored_at"] = time.Now().UTC().Format(time.RFC3339)

	executor.logger.Info(
		"restore pipeline completed",
		slog.String("job_id", input.JobID),
		slog.String("artifact_path", input.Artifact.StoragePath),
		slog.String("target_driver", input.Target.Driver),
		slog.String("target_database", input.Target.Database),
	)

	return result, nil
}

func decompressFile(sourcePath string, destinationPath string) error {
	sourceFile, err := os.Open(sourcePath)
	if err != nil {
		return &StepError{
			Code:      "restore_decompress_source_open_failed",
			Message:   "could not open the compressed restore artifact",
			Retryable: true,
			Err:       err,
		}
	}
	defer sourceFile.Close()

	reader, err := gzip.NewReader(sourceFile)
	if err != nil {
		return &StepError{
			Code:      "restore_decompress_reader_failed",
			Message:   "could not initialize the gzip reader for the restore artifact",
			Retryable: true,
			Err:       err,
		}
	}
	defer reader.Close()

	destinationFile, err := os.OpenFile(destinationPath, os.O_CREATE|os.O_WRONLY|os.O_TRUNC, 0o600)
	if err != nil {
		return &StepError{
			Code:      "restore_decompress_destination_open_failed",
			Message:   "could not create the decompressed restore artifact file",
			Retryable: true,
			Err:       err,
		}
	}
	defer destinationFile.Close()

	if _, err := io.Copy(destinationFile, reader); err != nil {
		return &StepError{
			Code:      "restore_decompress_copy_failed",
			Message:   "could not decompress the restore artifact",
			Retryable: true,
			Err:       err,
		}
	}

	return nil
}

func decryptFile(sourcePath string, destinationPath string, passphrase string) error {
	sourceFile, err := os.Open(sourcePath)
	if err != nil {
		return &StepError{
			Code:      "restore_decrypt_source_open_failed",
			Message:   "could not open the encrypted restore artifact",
			Retryable: true,
			Err:       err,
		}
	}
	defer sourceFile.Close()

	fileInfo, err := sourceFile.Stat()
	if err != nil {
		return &StepError{
			Code:      "restore_decrypt_stat_failed",
			Message:   "could not inspect the encrypted restore artifact",
			Retryable: true,
			Err:       err,
		}
	}

	headerLength := int64(len(encryptionMagic) + 16 + aes.BlockSize)
	macLength := int64(sha256.Size)
	if fileInfo.Size() <= headerLength+macLength {
		return &StepError{
			Code:      "restore_decrypt_invalid_header",
			Message:   "the encrypted restore artifact is truncated or malformed",
			Retryable: false,
		}
	}

	header := make([]byte, headerLength)
	if _, err := io.ReadFull(sourceFile, header); err != nil {
		return &StepError{
			Code:      "restore_decrypt_header_read_failed",
			Message:   "could not read the encrypted restore artifact header",
			Retryable: true,
			Err:       err,
		}
	}

	if string(header[:len(encryptionMagic)]) != encryptionMagic {
		return &StepError{
			Code:      "restore_decrypt_magic_mismatch",
			Message:   "the encrypted restore artifact uses an unknown header format",
			Retryable: false,
		}
	}

	salt := header[len(encryptionMagic) : len(encryptionMagic)+16]
	iv := header[len(encryptionMagic)+16:]

	keyMaterial := pbkdf2.Key([]byte(passphrase), salt, 120000, 64, sha256.New)
	encryptionKey := keyMaterial[:32]
	macKey := keyMaterial[32:]

	if err := verifyEncryptedFileMAC(sourceFile, header, macKey, fileInfo.Size(), macLength); err != nil {
		return err
	}

	if _, err := sourceFile.Seek(headerLength, io.SeekStart); err != nil {
		return &StepError{
			Code:      "restore_decrypt_seek_failed",
			Message:   "could not reposition the encrypted restore artifact for decryption",
			Retryable: true,
			Err:       err,
		}
	}

	block, err := aes.NewCipher(encryptionKey)
	if err != nil {
		return &StepError{
			Code:      "restore_decrypt_cipher_failed",
			Message:   "could not initialize AES decryption for the restore artifact",
			Retryable: true,
			Err:       err,
		}
	}

	destinationFile, err := os.OpenFile(destinationPath, os.O_CREATE|os.O_WRONLY|os.O_TRUNC, 0o600)
	if err != nil {
		return &StepError{
			Code:      "restore_decrypt_destination_open_failed",
			Message:   "could not create the decrypted restore artifact file",
			Retryable: true,
			Err:       err,
		}
	}
	defer destinationFile.Close()

	stream := cipher.NewCTR(block, iv)
	buffer := make([]byte, 64*1024)
	ciphertextSize := fileInfo.Size() - headerLength - macLength
	remaining := ciphertextSize

	for remaining > 0 {
		chunkSize := int64(len(buffer))
		if remaining < chunkSize {
			chunkSize = remaining
		}

		readBytes, err := io.ReadFull(sourceFile, buffer[:chunkSize])
		if err != nil {
			return &StepError{
				Code:      "restore_decrypt_read_failed",
				Message:   "could not read encrypted restore artifact data",
				Retryable: true,
				Err:       err,
			}
		}

		chunk := append([]byte(nil), buffer[:readBytes]...)
		stream.XORKeyStream(chunk, chunk)

		if _, err := destinationFile.Write(chunk); err != nil {
			return &StepError{
				Code:      "restore_decrypt_write_failed",
				Message:   "could not write decrypted restore artifact data",
				Retryable: true,
				Err:       err,
			}
		}

		remaining -= int64(readBytes)
	}

	return nil
}

func verifyEncryptedFileMAC(
	file *os.File,
	header []byte,
	macKey []byte,
	fileSize int64,
	macLength int64,
) error {
	mac := hmac.New(sha256.New, macKey)
	if _, err := mac.Write(header); err != nil {
		return &StepError{
			Code:      "restore_decrypt_hmac_init_failed",
			Message:   "could not initialize restore artifact integrity validation",
			Retryable: true,
			Err:       err,
		}
	}

	ciphertextSize := fileSize - int64(len(header)) - macLength
	if _, err := file.Seek(int64(len(header)), io.SeekStart); err != nil {
		return &StepError{
			Code:      "restore_decrypt_seek_failed",
			Message:   "could not reposition the encrypted restore artifact for integrity validation",
			Retryable: true,
			Err:       err,
		}
	}

	if _, err := io.CopyN(mac, file, ciphertextSize); err != nil {
		return &StepError{
			Code:      "restore_decrypt_hmac_copy_failed",
			Message:   "could not verify the encrypted restore artifact integrity",
			Retryable: true,
			Err:       err,
		}
	}

	expectedMAC := make([]byte, macLength)
	if _, err := io.ReadFull(file, expectedMAC); err != nil {
		return &StepError{
			Code:      "restore_decrypt_mac_read_failed",
			Message:   "could not read the encrypted restore artifact integrity footer",
			Retryable: true,
			Err:       err,
		}
	}

	if !hmac.Equal(expectedMAC, mac.Sum(nil)) {
		return &StepError{
			Code:      "restore_decrypt_mac_mismatch",
			Message:   "the encrypted restore artifact integrity check failed",
			Retryable: false,
		}
	}

	return nil
}
