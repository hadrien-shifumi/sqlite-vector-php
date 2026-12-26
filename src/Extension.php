<?php

declare(strict_types=1);

namespace SqliteVector;

use PDO;
use PDOException;
use Pdo\Sqlite as PdoSqlite;
use RuntimeException;

final class Extension
{
    public static function platform(string $osFamily, string $machine): string
    {
        $os = match ($osFamily) {
            'Linux' => 'linux',
            'Darwin' => 'macos',
            'Windows' => 'windows',
            default => throw new RuntimeException("Unsupported OS family: [{$osFamily}]."),
        };
        $arch = match (strtolower($machine)) {
            'x86_64', 'amd64' => 'x86_64',
            'arm64', 'aarch64' => 'arm64',
            default => throw new RuntimeException("Unsupported machine: [{$machine}]."),
        };

        return $os . '-' . $arch;
    }

    public static function binaryName(string $osFamily): string
    {
        return match ($osFamily) {
            'Linux' => 'vector.so',
            'Darwin' => 'vector.dylib',
            'Windows' => 'vector.dll',
            default => throw new RuntimeException("Unsupported OS family: [{$osFamily}]."),
        };
    }

    public static function binaryPath(): string
    {
        $override = getenv('SQLITE_VECTOR_BINARY');
        if (is_string($override) && $override !== '') {
            return $override;
        }

        return dirname(__DIR__) . '/bin/'
            . self::platform(PHP_OS_FAMILY, php_uname('m')) . '/'
            . self::binaryName(PHP_OS_FAMILY);
    }

    public static function load(PDO $pdo, ?string $path = null): void
    {
        if (!$pdo instanceof PdoSqlite) {
            throw new RuntimeException(
                'Loading the sqlite-vector extension requires a Pdo\Sqlite connection (PHP 8.4+): '
                . "create it with PDO::connect('sqlite:...') or new Pdo\Sqlite('sqlite:...'). "
                . 'Plain PDO connections cannot load extensions.'
            );
        }

        $path ??= self::binaryPath();
        if (!is_file($path)) {
            throw new RuntimeException(
                "sqlite-vector binary not found at [{$path}]. "
                . 'Download it from https://github.com/sqliteai/sqlite-vector/releases (see README).'
            );
        }

        try {
            $pdo->loadExtension($path);
        } catch (PDOException $e) {
            throw new RuntimeException(
                "Failed to load the sqlite-vector extension from [{$path}]: {$e->getMessage()}",
                0,
                $e
            );
        }
    }
}
