<?php

namespace Tests\Unit\Application\DatabaseConnections;

use App\Application\DatabaseConnections\Support\DatabaseConnectionTester;
use App\Application\Infrastructure\Networking\NetworkAddressResolver;
use App\Application\Infrastructure\Networking\SafeNetworkTargetValidator;
use App\Application\Infrastructure\Networking\UnsafeNetworkTargetException;
use App\Models\DatabaseConnection;
use Tests\TestCase;

class DatabaseConnectionTesterTest extends TestCase
{
    public function test_postgres_connection_tests_pin_the_validated_ip_and_preserve_the_tls_server_name(): void
    {
        $tester = new RecordingDatabaseConnectionTester(new SafeNetworkTargetValidator(
            new StaticNetworkAddressResolver([
                'analytics.example.com' => ['93.184.216.34'],
            ]),
        ));

        $tester(new DatabaseConnection([
            'driver' => 'postgres',
            'host' => 'analytics.example.com',
            'port' => 5432,
            'database' => 'analytics',
            'username' => 'analytics_user',
            'password' => 'secret',
            'ssl_mode' => 'verify-full',
        ]));

        $this->assertSame(
            'pgsql:host=analytics.example.com;hostaddr=93.184.216.34;port=5432;dbname=analytics;sslmode=verify-full;connect_timeout=3',
            $tester->recordedDsn,
        );
        $this->assertSame('analytics_user', $tester->recordedUsername);
        $this->assertSame('secret', $tester->recordedPassword);
    }

    public function test_mysql_connection_tests_use_the_validated_ip_directly(): void
    {
        $tester = new RecordingDatabaseConnectionTester(new SafeNetworkTargetValidator(
            new StaticNetworkAddressResolver([
                'mysql.example.com' => ['93.184.216.34'],
            ]),
        ));

        $tester(new DatabaseConnection([
            'driver' => 'mysql',
            'host' => 'mysql.example.com',
            'port' => 3306,
            'database' => 'platform',
            'username' => 'backup_user',
            'password' => 'secret',
            'ssl_mode' => 'preferred',
        ]));

        $this->assertSame(
            'mysql:host=93.184.216.34;port=3306;dbname=platform;charset=utf8mb4',
            $tester->recordedDsn,
        );
    }

    public function test_mysql_hostname_verifying_tls_modes_fail_closed_when_the_target_requires_dns_pinning(): void
    {
        $tester = new RecordingDatabaseConnectionTester(new SafeNetworkTargetValidator(
            new StaticNetworkAddressResolver([
                'mysql.example.com' => ['93.184.216.34'],
            ]),
        ));

        $this->expectException(UnsafeNetworkTargetException::class);
        $this->expectExceptionMessage(
            'MySQL connection tests cannot safely combine hostname-verifying TLS with DNS-pinned hostname targets yet.',
        );

        $tester(new DatabaseConnection([
            'driver' => 'mysql',
            'host' => 'mysql.example.com',
            'port' => 3306,
            'database' => 'platform',
            'username' => 'backup_user',
            'password' => 'secret',
            'ssl_mode' => 'verify_identity',
        ]));
    }
}

class RecordingDatabaseConnectionTester extends DatabaseConnectionTester
{
    public ?string $recordedDsn = null;

    public ?string $recordedUsername = null;

    public ?string $recordedPassword = null;

    /**
     * @param  array<int|string, mixed>  $options
     */
    protected function connect(string $dsn, string $username, string $password, array $options): void
    {
        $this->recordedDsn = $dsn;
        $this->recordedUsername = $username;
        $this->recordedPassword = $password;
    }
}

class StaticNetworkAddressResolver implements NetworkAddressResolver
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
