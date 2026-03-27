<?php

namespace App\Application\DatabaseConnections\Support;

use App\Application\Infrastructure\Networking\SafeNetworkTargetValidator;
use App\Domain\DatabaseConnections\Enums\DatabaseConnectionDriver;
use App\Models\DatabaseConnection;
use PDO;

class DatabaseConnectionTester
{
    public function __construct(
        private readonly SafeNetworkTargetValidator $safeNetworkTargets,
    ) {}

    public function __invoke(DatabaseConnection $databaseConnection): string
    {
        $this->safeNetworkTargets->validateHost(
            $databaseConnection->host,
            'database_connection_test',
        );

        $connectTimeoutSeconds = max(1, (int) config('network-targets.database_connect_timeout_seconds', 3));
        $postgresOptions = $databaseConnection->ssl_mode !== null && $databaseConnection->ssl_mode !== ''
            ? ';sslmode='.$databaseConnection->ssl_mode
            : '';
        $postgresOptions .= ';connect_timeout='.$connectTimeoutSeconds;

        $dsn = match ($databaseConnection->driver) {
            DatabaseConnectionDriver::Mysql => sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                $databaseConnection->host,
                $databaseConnection->port,
                $databaseConnection->database,
            ),
            DatabaseConnectionDriver::Postgres => sprintf(
                'pgsql:host=%s;port=%d;dbname=%s%s',
                $databaseConnection->host,
                $databaseConnection->port,
                $databaseConnection->database,
                $postgresOptions,
            ),
        };

        $pdo = new PDO(
            $dsn,
            $databaseConnection->username,
            $databaseConnection->password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => $connectTimeoutSeconds,
            ],
        );

        $pdo = null;

        return 'Database connection verified successfully.';
    }
}
