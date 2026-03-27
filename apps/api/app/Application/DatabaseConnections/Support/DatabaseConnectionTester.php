<?php

namespace App\Application\DatabaseConnections\Support;

use App\Application\Infrastructure\Networking\SafeNetworkTargetValidator;
use App\Application\Infrastructure\Networking\UnsafeNetworkTargetException;
use App\Application\Infrastructure\Networking\ValidatedNetworkTarget;
use App\Domain\DatabaseConnections\Enums\DatabaseConnectionDriver;
use App\Models\DatabaseConnection;
use Illuminate\Support\Str;
use PDO;

class DatabaseConnectionTester
{
    public function __construct(
        private readonly SafeNetworkTargetValidator $safeNetworkTargets,
    ) {}

    public function __invoke(DatabaseConnection $databaseConnection): string
    {
        $validatedTarget = $this->safeNetworkTargets->validateHost(
            $databaseConnection->host,
            $databaseConnection->port,
            'database_connection_test',
        );

        $connectTimeoutSeconds = max(1, (int) config('network-targets.database_connect_timeout_seconds', 3));

        $dsn = match ($databaseConnection->driver) {
            DatabaseConnectionDriver::Mysql => $this->buildMysqlDsn(
                $databaseConnection,
                $validatedTarget,
            ),
            DatabaseConnectionDriver::Postgres => $this->buildPostgresDsn(
                $databaseConnection,
                $validatedTarget,
                $connectTimeoutSeconds,
            ),
        };

        $this->connect(
            $dsn,
            $databaseConnection->username,
            $databaseConnection->password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => $connectTimeoutSeconds,
            ],
        );

        return 'Database connection verified successfully.';
    }

    protected function connect(string $dsn, string $username, string $password, array $options): void
    {
        $pdo = new PDO($dsn, $username, $password, $options);
        $pdo = null;
    }

    private function buildMysqlDsn(
        DatabaseConnection $databaseConnection,
        ValidatedNetworkTarget $validatedTarget,
    ): string {
        $sslMode = Str::of((string) $databaseConnection->ssl_mode)
            ->trim()
            ->lower()
            ->toString();

        if (in_array($sslMode, ['verify_identity', 'verify-full'], true) && $validatedTarget->requiresPinnedResolution()) {
            throw new UnsafeNetworkTargetException(
                reason: 'tls_hostname_pinning_unsupported',
                message: 'MySQL connection tests cannot safely combine hostname-verifying TLS with DNS-pinned hostname targets yet.',
                meta: [
                    'host' => $validatedTarget->originalHost,
                    'validated_ip' => $validatedTarget->validatedIp,
                    'driver' => DatabaseConnectionDriver::Mysql->value,
                    'ssl_mode' => $databaseConnection->ssl_mode,
                ],
            );
        }

        return sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $validatedTarget->validatedIp,
            $databaseConnection->port,
            $databaseConnection->database,
        );
    }

    private function buildPostgresDsn(
        DatabaseConnection $databaseConnection,
        ValidatedNetworkTarget $validatedTarget,
        int $connectTimeoutSeconds,
    ): string {
        $parts = $validatedTarget->requiresPinnedResolution()
            ? [
                'host='.$validatedTarget->originalHost,
                'hostaddr='.$validatedTarget->validatedIp,
            ]
            : [
                'host='.$validatedTarget->validatedIp,
            ];

        $parts[] = 'port='.$databaseConnection->port;
        $parts[] = 'dbname='.$databaseConnection->database;

        if ($databaseConnection->ssl_mode !== null && $databaseConnection->ssl_mode !== '') {
            $parts[] = 'sslmode='.$databaseConnection->ssl_mode;
        }

        $parts[] = 'connect_timeout='.$connectTimeoutSeconds;

        return 'pgsql:'.implode(';', $parts);
    }
}
