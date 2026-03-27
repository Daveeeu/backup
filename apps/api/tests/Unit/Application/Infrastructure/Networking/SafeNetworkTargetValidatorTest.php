<?php

namespace Tests\Unit\Application\Infrastructure\Networking;

use App\Application\Infrastructure\Networking\NetworkAddressResolver;
use App\Application\Infrastructure\Networking\SafeNetworkTargetValidator;
use App\Application\Infrastructure\Networking\UnsafeNetworkTargetException;
use Tests\TestCase;

class SafeNetworkTargetValidatorTest extends TestCase
{
    public function test_it_blocks_localhost_and_internal_domains(): void
    {
        $validator = new SafeNetworkTargetValidator(new FakeNetworkAddressResolver([
            'localhost' => ['127.0.0.1'],
            'db.internal' => ['192.168.1.25'],
        ]));

        try {
            $validator->validateHost('localhost', null, 'database_connection_test');
            $this->fail('Expected localhost to be blocked.');
        } catch (UnsafeNetworkTargetException $exception) {
            $this->assertSame('blocked_hostname', $exception->reason());
        }

        try {
            $validator->validateHost('db.internal', null, 'database_connection_test');
            $this->fail('Expected .internal host to be blocked.');
        } catch (UnsafeNetworkTargetException $exception) {
            $this->assertSame('blocked_hostname', $exception->reason());
        }
    }

    public function test_it_blocks_private_or_reserved_resolved_ips(): void
    {
        $validator = new SafeNetworkTargetValidator(new FakeNetworkAddressResolver([
            'db.example.com' => ['10.20.30.40'],
            'storage.example.com' => ['127.0.0.1'],
        ]));

        try {
            $validator->validateHost('db.example.com', null, 'database_connection_test');
            $this->fail('Expected private IP resolution to be blocked.');
        } catch (UnsafeNetworkTargetException $exception) {
            $this->assertSame('resolved_private_or_reserved_ip', $exception->reason());
        }

        try {
            $validator->validateUrl('https://storage.example.com', 'storage_target_connection_test');
            $this->fail('Expected loopback endpoint resolution to be blocked.');
        } catch (UnsafeNetworkTargetException $exception) {
            $this->assertSame('resolved_private_or_reserved_ip', $exception->reason());
        }
    }

    public function test_it_allows_public_hosts(): void
    {
        $validator = new SafeNetworkTargetValidator(new FakeNetworkAddressResolver([
            'db.example.com' => ['93.184.216.34'],
            'storage.example.com' => ['93.184.216.34'],
        ]));

        $databaseTarget = $validator->validateHost('db.example.com', 5432, 'database_connection_test');
        $storageTarget = $validator->validateUrl('https://storage.example.com', 'storage_target_connection_test');

        $this->assertSame('93.184.216.34', $databaseTarget->validatedIp);
        $this->assertSame(5432, $databaseTarget->port);
        $this->assertSame('db.example.com', $databaseTarget->tlsServerName);
        $this->assertNotNull($storageTarget);
        $this->assertSame('https', $storageTarget->scheme);
        $this->assertSame(443, $storageTarget->port);
        $this->assertSame('storage.example.com', $storageTarget->tlsServerName);
    }

    public function test_it_blocks_mixed_public_and_private_resolution_sets(): void
    {
        $validator = new SafeNetworkTargetValidator(new FakeNetworkAddressResolver([
            'db.example.com' => ['93.184.216.34', '10.20.30.40'],
        ]));

        try {
            $validator->validateHost('db.example.com', 5432, 'database_connection_test');
            $this->fail('Expected mixed public/private resolution to be blocked.');
        } catch (UnsafeNetworkTargetException $exception) {
            $this->assertSame('resolved_private_or_reserved_ip', $exception->reason());
        }
    }

    public function test_it_blocks_non_http_storage_endpoint_schemes(): void
    {
        $validator = new SafeNetworkTargetValidator(new FakeNetworkAddressResolver([
            'storage.example.com' => ['93.184.216.34'],
        ]));

        try {
            $validator->validateUrl('ftp://storage.example.com', 'storage_target_connection_test');
            $this->fail('Expected non-HTTP storage endpoint schemes to be blocked.');
        } catch (UnsafeNetworkTargetException $exception) {
            $this->assertSame('invalid_url_scheme', $exception->reason());
        }
    }

    public function test_allowlist_can_override_private_resolution(): void
    {
        config([
            'network-targets.allowlist_hosts' => ['db.internal'],
            'network-targets.allowlist_cidrs' => ['10.0.0.0/8'],
        ]);

        $validator = new SafeNetworkTargetValidator(new FakeNetworkAddressResolver([
            'db.internal' => ['10.20.30.40'],
        ]));

        $target = $validator->validateHost('db.internal', 5432, 'database_connection_test');

        $this->assertSame('10.20.30.40', $target->validatedIp);
        $this->assertSame(5432, $target->port);
    }
}

class FakeNetworkAddressResolver implements NetworkAddressResolver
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
