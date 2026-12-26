<?php

declare(strict_types=1);

namespace SqliteVector;

use RuntimeException;
use SQLite3;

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

    public static function assertLoadable(string $path, string $extensionDir): void
    {
        if (!is_file($path)) {
            throw new RuntimeException(
                "sqlite-vector binary not found at [{$path}]. "
                . 'Download it from https://github.com/sqliteai/sqlite-vector/releases (see README).'
            );
        }
        if ($extensionDir === '') {
            throw new RuntimeException(
                'SQLite extension loading is disabled: set sqlite3.extension_dir in your php.ini '
                . 'to the directory containing the sqlite-vector binary [' . dirname($path) . '].'
            );
        }
        if (realpath($extensionDir) !== realpath(dirname($path))) {
            throw new RuntimeException(
                "sqlite3.extension_dir [{$extensionDir}] must point to the directory containing the "
                . 'sqlite-vector binary [' . dirname($path) . ']: PHP prefixes loadExtension() names with this directory.'
            );
        }
    }

    public static function load(SQLite3 $db, ?string $path = null): void
    {
        $path ??= self::binaryPath();
        self::assertLoadable($path, ini_get('sqlite3.extension_dir') ?: '');

        if (!@$db->loadExtension(basename($path))) {
            throw new RuntimeException("Failed to load the sqlite-vector extension from [{$path}].");
        }
    }
}
