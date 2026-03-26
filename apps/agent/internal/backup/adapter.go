package backup

import "context"

type BackupAdapter interface {
	Driver() string
	TestConnection(ctx context.Context, target DatabaseTarget) error
	Dump(ctx context.Context, target DatabaseTarget, destinationPath string) error
}

type RestoreAdapter interface {
	Driver() string
	TestRestoreConnection(ctx context.Context, target RestoreTarget) error
	PrepareRestoreTarget(ctx context.Context, target RestoreTarget) error
	Restore(ctx context.Context, target RestoreTarget, sourcePath string) error
}

type Adapter interface {
	BackupAdapter
	RestoreAdapter
}

type Uploader interface {
	TestConnection(ctx context.Context, target StorageTarget) error
	UploadFile(
		ctx context.Context,
		target StorageTarget,
		sourcePath string,
		objectKey string,
		contentType string,
		metadata map[string]string,
	) (UploadResult, error)
	DownloadFile(
		ctx context.Context,
		target StorageTarget,
		objectKey string,
		destinationPath string,
	) (DownloadResult, error)
}
