<?php

namespace Tests\Unit\Application\StorageTargets;

use App\Application\Infrastructure\Networking\NetworkAddressResolver;
use App\Application\Infrastructure\Networking\SafeNetworkTargetValidator;
use App\Application\Infrastructure\Networking\UnsafeNetworkTargetException;
use App\Application\StorageTargets\Support\StorageTargetConnectionTester;
use App\Models\StorageTarget;
use Tests\TestCase;

class StorageTargetConnectionTesterTest extends TestCase
{
    public function test_hostname_endpoints_use_curl_resolve_pinning(): void
    {
        if (! defined('CURLOPT_RESOLVE')) {
            $this->markTestSkipped('cURL resolve pinning is unavailable in this PHP runtime.');
        }

        $tester = new RecordingStorageTargetConnectionTester(new SafeNetworkTargetValidator(
            new StaticStorageResolver([
                'storage.example.com' => ['93.184.216.34'],
            ]),
        ));

        $tester(new StorageTarget([
            'provider' => 's3',
            'bucket' => 'workspace-bucket',
            'region' => 'eu-central-1',
            'endpoint' => 'https://storage.example.com',
            'access_key' => 'AKIATEST',
            'secret_key' => 'secret',
        ]));

        $this->assertSame(
            [
                'storage.example.com:443:93.184.216.34',
                'workspace-bucket.storage.example.com:443:93.184.216.34',
            ],
            $tester->recordedConfig['http']['curl'][CURLOPT_RESOLVE] ?? null,
        );
    }

    public function test_ip_endpoints_do_not_need_dns_pinning(): void
    {
        $tester = new RecordingStorageTargetConnectionTester(new SafeNetworkTargetValidator(
            new StaticStorageResolver([
                '93.184.216.34' => ['93.184.216.34'],
            ]),
        ));

        $tester(new StorageTarget([
            'provider' => 'minio',
            'bucket' => 'workspace-bucket',
            'region' => 'eu-central-1',
            'endpoint' => 'https://93.184.216.34:9443',
            'access_key' => 'AKIATEST',
            'secret_key' => 'secret',
        ]));

        $this->assertArrayNotHasKey('curl', $tester->recordedConfig['http']);
    }

    public function test_hostname_endpoints_fail_closed_without_curl_dns_pinning_support(): void
    {
        $tester = new RecordingStorageTargetConnectionTester(new SafeNetworkTargetValidator(
            new StaticStorageResolver([
                'storage.example.com' => ['93.184.216.34'],
            ]),
        ), false);

        $this->expectException(UnsafeNetworkTargetException::class);
        $this->expectExceptionMessage(
            'Storage connection tests require cURL DNS pinning for hostname-based endpoints. Use an IP endpoint or enable the PHP cURL extension.',
        );

        $tester(new StorageTarget([
            'provider' => 's3',
            'bucket' => 'workspace-bucket',
            'region' => 'eu-central-1',
            'endpoint' => 'https://storage.example.com',
            'access_key' => 'AKIATEST',
            'secret_key' => 'secret',
        ]));
    }
}

class RecordingStorageTargetConnectionTester extends StorageTargetConnectionTester
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        SafeNetworkTargetValidator $safeNetworkTargets,
        private readonly bool $supportsCurlResolve = true,
    ) {
        parent::__construct($safeNetworkTargets);
    }

    /**
     * @var array<string, mixed>
     */
    public array $recordedConfig = [];

    protected function createClient(array $config): mixed
    {
        $this->recordedConfig = $config;

        return new \stdClass;
    }

    protected function headBucket(mixed $client, array $arguments): void
    {
        // No-op. The config assembly is the behavior under test.
    }

    protected function supportsCurlResolvePinning(): bool
    {
        return $this->supportsCurlResolve;
    }
}

class StaticStorageResolver implements NetworkAddressResolver
{
    /**
     * @param  array<string, list<string>>  $records
     */
    public function __construct(
        private readonly array $records,
    ) {}

    public function resolve(string $host): array
    {
        return $this->records[$host] ?? [];
    }
}
