<?php

namespace App\Application\StorageTargets\Support;

use App\Domain\StorageTargets\Enums\StorageTargetProvider;
use App\Models\StorageTarget;
use Aws\S3\S3Client;

class StorageTargetConnectionTester
{
    public function __invoke(StorageTarget $storageTarget): string
    {
        $client = new S3Client(array_filter([
            'version' => 'latest',
            'region' => $storageTarget->region,
            'endpoint' => $storageTarget->endpoint,
            'use_path_style_endpoint' => $storageTarget->provider === StorageTargetProvider::Minio,
            'credentials' => [
                'key' => $storageTarget->access_key,
                'secret' => $storageTarget->secret_key,
            ],
            'http' => [
                'connect_timeout' => 5,
                'timeout' => 10,
            ],
        ], static fn (mixed $value): bool => $value !== null));

        $client->headBucket([
            'Bucket' => $storageTarget->bucket,
        ]);

        return 'Storage target connection verified successfully.';
    }
}
