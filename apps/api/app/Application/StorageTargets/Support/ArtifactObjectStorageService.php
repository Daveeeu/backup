<?php

namespace App\Application\StorageTargets\Support;

use App\Domain\StorageTargets\Enums\StorageTargetProvider;
use App\Models\BackupArtifact;
use Aws\S3\S3Client;
use RuntimeException;

class ArtifactObjectStorageService
{
    public function __construct(
        private readonly PlatformManagedStorageService $platformManagedStorage,
    ) {}

    public function deleteArtifactObject(BackupArtifact $artifact): void
    {
        if ($artifact->isPlatformManaged()) {
            $this->platformManagedStorage->deleteArtifactObject($artifact);

            return;
        }

        $storageTarget = $artifact->storageTarget;

        if ($storageTarget === null) {
            throw new RuntimeException('The original storage target is no longer available for purge.');
        }

        if (! is_string($storageTarget->access_key) || trim($storageTarget->access_key) === '') {
            throw new RuntimeException('The storage target access key is unavailable for purge.');
        }

        if (! is_string($storageTarget->secret_key) || trim($storageTarget->secret_key) === '') {
            throw new RuntimeException('The storage target secret key is unavailable for purge.');
        }

        $this->clientForStorageTarget($storageTarget)->deleteObject([
            'Bucket' => trim((string) ($artifact->storage_bucket ?: $storageTarget->bucket)),
            'Key' => trim((string) $artifact->storage_path),
        ]);
    }

    private function clientForStorageTarget(\App\Models\StorageTarget $storageTarget): S3Client
    {
        return new S3Client(array_filter([
            'version' => 'latest',
            'region' => $storageTarget->region ?: 'us-east-1',
            'endpoint' => $storageTarget->endpoint,
            'use_path_style_endpoint' => $storageTarget->provider === StorageTargetProvider::Minio,
            'credentials' => [
                'key' => $storageTarget->access_key,
                'secret' => $storageTarget->secret_key,
            ],
            'http' => [
                'connect_timeout' => 5,
                'timeout' => 15,
            ],
        ], static fn (mixed $value): bool => $value !== null));
    }
}
