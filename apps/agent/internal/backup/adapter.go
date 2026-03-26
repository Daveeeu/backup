package backup

import "context"

type Adapter interface {
	Driver() string
	TestConnection(ctx context.Context, target DatabaseTarget) error
	Dump(ctx context.Context, target DatabaseTarget, destinationPath string) error
}

type RestoreAdapter interface {
	Restore(ctx context.Context, target DatabaseTarget, sourcePath string) error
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
}
