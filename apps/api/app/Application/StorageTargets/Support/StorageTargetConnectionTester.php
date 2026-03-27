<?php

namespace App\Application\StorageTargets\Support;

use App\Application\Infrastructure\Networking\SafeNetworkTargetValidator;
use App\Application\Infrastructure\Networking\UnsafeNetworkTargetException;
use App\Application\Infrastructure\Networking\ValidatedNetworkTarget;
use App\Domain\StorageTargets\Enums\StorageTargetProvider;
use App\Models\StorageTarget;
use Aws\S3\S3Client;
use Illuminate\Support\Arr;

class StorageTargetConnectionTester
{
    public function __construct(
        private readonly SafeNetworkTargetValidator $safeNetworkTargets,
    ) {}

    public function __invoke(StorageTarget $storageTarget): string
    {
        $validatedTarget = $this->safeNetworkTargets->validateUrl(
            $storageTarget->endpoint,
            'storage_target_connection_test',
        );

        $client = $this->createClient($this->buildClientConfig(
            $storageTarget,
            $validatedTarget,
        ));

        $this->headBucket($client, [
            'Bucket' => $storageTarget->bucket,
        ]);

        return 'Storage target connection verified successfully.';
    }

    protected function createClient(array $config): mixed
    {
        return new S3Client($config);
    }

    protected function headBucket(mixed $client, array $arguments): void
    {
        $client->headBucket($arguments);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildClientConfig(
        StorageTarget $storageTarget,
        ?ValidatedNetworkTarget $validatedTarget,
    ): array {
        $config = array_filter([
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
        ], static fn (mixed $value): bool => $value !== null);

        if ($validatedTarget === null || ! $validatedTarget->requiresPinnedResolution()) {
            return $config;
        }

        $curlResolveEntries = $this->buildCurlResolveEntries($storageTarget, $validatedTarget);

        if (! $this->supportsCurlResolvePinning() || $curlResolveEntries === []) {
            throw new UnsafeNetworkTargetException(
                reason: 'dns_pinning_unavailable',
                message: 'Storage connection tests require cURL DNS pinning for hostname-based endpoints. Use an IP endpoint or enable the PHP cURL extension.',
                meta: [
                    'host' => $validatedTarget->originalHost,
                    'validated_ip' => $validatedTarget->validatedIp,
                    'scheme' => $validatedTarget->scheme,
                    'port' => $validatedTarget->port,
                ],
            );
        }

        $config['http']['curl'][CURLOPT_RESOLVE] = $curlResolveEntries;

        return $config;
    }

    protected function supportsCurlResolvePinning(): bool
    {
        return extension_loaded('curl') && defined('CURLOPT_RESOLVE');
    }

    /**
     * @return list<string>
     */
    private function buildCurlResolveEntries(
        StorageTarget $storageTarget,
        ValidatedNetworkTarget $validatedTarget,
    ): array {
        $entries = array_filter([
            $validatedTarget->curlResolveEntry(),
            $this->buildBucketHostCurlResolveEntry($storageTarget, $validatedTarget),
        ]);

        return array_values(array_unique(Arr::where($entries, static fn (mixed $entry): bool => is_string($entry))));
    }

    private function buildBucketHostCurlResolveEntry(
        StorageTarget $storageTarget,
        ValidatedNetworkTarget $validatedTarget,
    ): ?string {
        if ($storageTarget->provider === StorageTargetProvider::Minio) {
            return null;
        }

        if (
            ! S3Client::isBucketDnsCompatible($storageTarget->bucket)
            || ($validatedTarget->scheme === 'https' && str_contains($storageTarget->bucket, '.'))
        ) {
            return null;
        }

        return $validatedTarget->curlResolveEntryForHost(sprintf(
            '%s.%s',
            $storageTarget->bucket,
            $validatedTarget->originalHost,
        ));
    }
}
