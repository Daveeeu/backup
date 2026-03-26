package backup

import (
	"context"
	"io"
	"net/http"
	"os"
	"strings"
	"time"

	"github.com/aws/aws-sdk-go-v2/aws"
	"github.com/aws/aws-sdk-go-v2/credentials"
	"github.com/aws/aws-sdk-go-v2/service/s3"
)

type S3Uploader struct {
	httpTimeout time.Duration
}

func NewS3Uploader(httpTimeout time.Duration) *S3Uploader {
	return &S3Uploader{
		httpTimeout: httpTimeout,
	}
}

func (uploader *S3Uploader) TestConnection(ctx context.Context, target StorageTarget) error {
	client := uploader.client(target)

	_, err := client.HeadBucket(ctx, &s3.HeadBucketInput{
		Bucket: aws.String(target.Bucket),
	})
	if err != nil {
		return &StepError{
			Code:      "storage_head_bucket_failed",
			Message:   "could not access the configured S3-compatible bucket",
			Retryable: true,
			Err:       err,
		}
	}

	return nil
}

func (uploader *S3Uploader) UploadFile(
	ctx context.Context,
	target StorageTarget,
	sourcePath string,
	objectKey string,
	contentType string,
	metadata map[string]string,
) (UploadResult, error) {
	client := uploader.client(target)

	file, err := os.Open(sourcePath)
	if err != nil {
		return UploadResult{}, &StepError{
			Code:      "artifact_open_failed",
			Message:   "could not open the prepared artifact for upload",
			Retryable: true,
			Err:       err,
		}
	}
	defer file.Close()

	fileInfo, err := file.Stat()
	if err != nil {
		return UploadResult{}, &StepError{
			Code:      "artifact_stat_failed",
			Message:   "could not inspect the prepared artifact",
			Retryable: true,
			Err:       err,
		}
	}

	output, err := client.PutObject(ctx, &s3.PutObjectInput{
		Bucket:        aws.String(target.Bucket),
		Key:           aws.String(objectKey),
		Body:          file,
		ContentLength: aws.Int64(fileInfo.Size()),
		ContentType:   aws.String(contentType),
		Metadata:      metadata,
	})
	if err != nil {
		return UploadResult{}, &StepError{
			Code:      "storage_upload_failed",
			Message:   "could not upload the artifact to the configured S3-compatible bucket",
			Retryable: true,
			Err:       err,
		}
	}

	storageVersion := ""
	if output.VersionId != nil {
		storageVersion = aws.ToString(output.VersionId)
	}

	return UploadResult{
		Provider:       target.Provider,
		Bucket:         target.Bucket,
		Path:           objectKey,
		Region:         defaultRegion(target.Region),
		Endpoint:       strings.TrimSpace(target.Endpoint),
		ContentType:    contentType,
		UploadedAt:     time.Now().UTC(),
		StorageETag:    strings.Trim(aws.ToString(output.ETag), `"`),
		StorageVersion: storageVersion,
	}, nil
}

func (uploader *S3Uploader) DownloadFile(
	ctx context.Context,
	target StorageTarget,
	objectKey string,
	destinationPath string,
) (DownloadResult, error) {
	client := uploader.client(target)

	output, err := client.GetObject(ctx, &s3.GetObjectInput{
		Bucket: aws.String(target.Bucket),
		Key:    aws.String(objectKey),
	})
	if err != nil {
		return DownloadResult{}, &StepError{
			Code:      "storage_download_failed",
			Message:   "could not download the restore artifact from the configured S3-compatible bucket",
			Retryable: true,
			Err:       err,
		}
	}
	defer output.Body.Close()

	file, err := os.OpenFile(destinationPath, os.O_CREATE|os.O_WRONLY|os.O_TRUNC, 0o600)
	if err != nil {
		return DownloadResult{}, &StepError{
			Code:      "download_destination_open_failed",
			Message:   "could not create the local restore artifact file",
			Retryable: true,
			Err:       err,
		}
	}
	defer file.Close()

	written, err := io.Copy(file, output.Body)
	if err != nil {
		return DownloadResult{}, &StepError{
			Code:      "storage_download_copy_failed",
			Message:   "could not persist the downloaded restore artifact",
			Retryable: true,
			Err:       err,
		}
	}

	storageVersion := ""
	if output.VersionId != nil {
		storageVersion = aws.ToString(output.VersionId)
	}

	return DownloadResult{
		Provider:       target.Provider,
		Bucket:         target.Bucket,
		Path:           objectKey,
		Region:         defaultRegion(target.Region),
		Endpoint:       strings.TrimSpace(target.Endpoint),
		ContentType:    aws.ToString(output.ContentType),
		DownloadedAt:   time.Now().UTC(),
		StorageETag:    strings.Trim(aws.ToString(output.ETag), `"`),
		StorageVersion: storageVersion,
		SizeBytes:      written,
	}, nil
}

func (uploader *S3Uploader) client(target StorageTarget) *s3.Client {
	cfg := aws.Config{
		Region:      defaultRegion(target.Region),
		Credentials: aws.NewCredentialsCache(credentials.NewStaticCredentialsProvider(target.AccessKey, target.SecretKey, "")),
		HTTPClient: &http.Client{
			Timeout: uploader.httpTimeout,
		},
	}

	return s3.NewFromConfig(cfg, func(options *s3.Options) {
		if endpoint := strings.TrimSpace(target.Endpoint); endpoint != "" {
			options.BaseEndpoint = aws.String(endpoint)
			options.UsePathStyle = true
		} else if strings.EqualFold(target.Provider, "minio") {
			options.UsePathStyle = true
		}
	})
}

func defaultRegion(region string) string {
	if strings.TrimSpace(region) == "" {
		return "us-east-1"
	}

	return strings.TrimSpace(region)
}
