<?php

declare(strict_types=1);

namespace SqliteVector\Doctrine;

use Doctrine\DBAL\Driver\AbstractSQLiteDriver;
use Doctrine\DBAL\Driver\PDO\Connection;
use PDO;
use RuntimeException;
use SqliteVector\Extension;

class SQLiteVectorDriver extends AbstractSQLiteDriver
{
    public function connect(array $params): Connection
    {
        $dsn = 'sqlite:';
        if (isset($params['path'])) {
            $dsn .= $params['path'];
        } elseif (!empty($params['memory'])) {
            $dsn .= ':memory:';
        }

        $pdo = PDO::connect(
            $dsn,
            $params['user'] ?? null,
            $params['password'] ?? null,
            $params['driverOptions'] ?? []
        );
        if ($pdo === false) {
            throw new RuntimeException("Could not create a SQLite connection for DSN [{$dsn}].");
        }

        $extensionPath = $params['extension_path'] ?? getenv('SQLITE_VECTOR_BINARY');
        if (is_string($extensionPath) && $extensionPath !== '') {
            Extension::load($pdo, $extensionPath);
        }

        return new Connection($pdo);
    }
}
