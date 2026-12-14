<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use RuntimeException;

final class ConnectionFactory
{
    public static function fromEnvironment(): PDO
    {
        $host = self::environmentValue('DB_HOST', 'db');
        $port = self::environmentValue('DB_PORT', '5432');
        $database = self::environmentValue('DB_NAME', 'sync');
        $username = self::environmentValue('DB_USER', 'sync');
        $password = self::environmentValue('DB_PASSWORD', 'sync');

        if (!ctype_digit($port) || (int) $port < 1 || (int) $port > 65535) {
            throw new RuntimeException('Invalid DB_PORT configuration.');
        }

        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s',
            $host,
            $port,
            $database
        );

        $pdo = new PDO(
            $dsn,
            $username,
            $password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );

        $pdo->exec("SET TIME ZONE 'UTC'");

        return $pdo;
    }

    private static function environmentValue(
        string $name,
        string $default
    ): string {
        $value = getenv($name);

        if ($value === false || $value === '') {
            return $default;
        }

        return $value;
    }
}