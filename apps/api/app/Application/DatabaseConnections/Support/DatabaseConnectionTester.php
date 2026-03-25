<?php

namespace App\Application\DatabaseConnections\Support;

use App\Domain\DatabaseConnections\Enums\DatabaseConnectionDriver;
use App\Models\DatabaseConnection;
use PDO;

class DatabaseConnectionTester
{
    public function __invoke(DatabaseConnection $databaseConnection): string
    {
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
                $databaseConnection->ssl_mode !== null && $databaseConnection->ssl_mode !== ''
                    ? ';sslmode='.$databaseConnection->ssl_mode
                    : '',
            ),
        };

        $pdo = new PDO(
            $dsn,
            $databaseConnection->username,
            $databaseConnection->password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 5,
            ],
        );

        $pdo = null;

        return 'Database connection verified successfully.';
    }
}
