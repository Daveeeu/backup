<?php

namespace App\Domain\DatabaseConnections\Enums;

enum DatabaseConnectionDriver: string
{
    case Postgres = 'postgres';
    case Mysql = 'mysql';
}
