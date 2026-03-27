<?php

namespace App\Application\StorageTargets\Support;

use App\Application\Infrastructure\Networking\SafeNetworkTargetValidator;
use App\Domain\StorageTargets\Enums\StorageTargetProvider;
use App\Models\StorageTarget;
use Aws\S3\S3Client;

class StorageTargetConnectionTester
{
    public function __construct(
        private readonly SafeNetworkTargetValidator $safeNetworkTargets,
    ) {}

    public function __invoke(StorageTarget $storageTarget): string
    {
        $this->safeNetworkTargets->validateUrl(
            $storageTarget->endpoint,
            'storage_target_connection_test',
        );

        $client = new S3Client(array_filter([
            'version' => 'latest',
            'region' => $storageTarget->region,
            'endpoint' => $storageTarget->endpoint,
            'use_path_style_endpoint' => $storageTarget->provider === StorageTargetProvider::Minio,
            'retries' => 0,
            'credentials' => [
                'key' => $storageTarget->access_key,
                'secret' => $storageTarget->secret_key,
            ],
            'http' => [
                'connect_timeout' => max(1, (int) config('network-targets.storage_connect_timeout_seconds', 3)),
                'timeout' => max(1, (int) config('network-targets.storage_request_timeout_seconds', 5)),
            ],
        ], static fn (mixed $value): bool => $value !== null));

        $client->headBucket([
            'Bucket' => $storageTarget->bucket,
        ]);

        return 'Storage target connection verified successfully.';
    }
}
