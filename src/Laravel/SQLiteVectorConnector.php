<?php

declare(strict_types=1);

namespace SqliteVector\Laravel;

use Illuminate\Database\Connectors\SQLiteConnector;
use SqliteVector\Extension;

class SQLiteVectorConnector extends SQLiteConnector
{
    public function __construct(private readonly ?string $extensionPath = null)
    {
    }

    public function createConnection($dsn, array $config, array $options)
    {
        $pdo = parent::createConnection($dsn, $config, $options);

        if ($this->extensionPath !== null && $this->extensionPath !== '') {
            Extension::load($pdo, $this->extensionPath);
        }

        return $pdo;
    }
}
