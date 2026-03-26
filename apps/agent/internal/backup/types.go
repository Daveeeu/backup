package backup

import (
	"context"
	"time"
)

type Options struct {
	BufferDir            string
	HTTPTimeout          time.Duration
	ConnectTimeout       time.Duration
	DumpTimeout          time.Duration
	ProcessTimeout       time.Duration
	UploadTimeout        time.Duration
	EncryptionPassphrase string
	PGDumpBinary         string
	MySQLDumpBinary      string
}

type Input struct {
	JobID    string
	Policy   PolicyOptions
	Database DatabaseTarget
	Storage  StorageTarget
}

type PolicyOptions struct {
	Name               string
	RetentionDays      int
	CompressionEnabled bool
	EncryptionEnabled  bool
}

type DatabaseTarget struct {
	Driver   string
	Host     string
	Port     int
	Database string
	Username string
	Password string
	SSLMode  string
}

type StorageTarget struct {
	Provider  string
	Bucket    string
	Region    string
	Endpoint  string
	AccessKey string
	SecretKey string
	Prefix    string
}

type ArtifactMetadata struct {
	Name                 string
	StorageProvider      string
	StorageBucket        string
	StorageRegion        string
	StorageEndpoint      string
	StoragePath          string
	SizeBytes            int64
	ChecksumSHA256       string
	CompressionAlgorithm string
	EncryptionAlgorithm  string
	EncryptionVersion    string
	UploadedAt           time.Time
	Metadata             map[string]any
}

type StepUpdate struct {
	JobID         string
	Step          string
	Progress      int
	StatusMessage string
	Details       map[string]any
}

type StepReporter interface {
	ReportStep(ctx context.Context, update StepUpdate) error
}

type StepReporterFunc func(ctx context.Context, update StepUpdate) error

func (fn StepReporterFunc) ReportStep(ctx context.Context, update StepUpdate) error {
	return fn(ctx, update)
}

type UploadResult struct {
	Provider       string
	Bucket         string
	Path           string
	Region         string
	Endpoint       string
	ContentType    string
	UploadedAt     time.Time
	StorageETag    string
	StorageVersion string
}

type StepError struct {
	Code      string
	Message   string
	Retryable bool
	Err       error
}

func (err *StepError) Error() string {
	return err.Message
}

func (err *StepError) Unwrap() error {
	return err.Err
}
