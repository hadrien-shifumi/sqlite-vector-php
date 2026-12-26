# sqlite-vector-php

PHP binding for [sqlite-vector](https://github.com/sqliteai/sqlite-vector) — production-grade vector search inside SQLite.

Pack PHP arrays as vector BLOBs, load the native extension, and run similarity scans through a small fluent API. All vector math stays inside the upstream C extension; this package only handles packing, loading and query building.

## Requirements

- PHP ^8.2 with the `sqlite3` extension (the binding targets the `SQLite3` class; PDO_SQLite does not expose extension loading)
- The sqlite-vector native binary for your platform

## Installation

```bash
composer require hadrien-shifumi/sqlite-vector
```

### 1. Download the native binary

Grab the archive for your platform from the [upstream releases](https://github.com/sqliteai/sqlite-vector/releases) (e.g. `vector-linux-x86_64-1.2.0.zip`) and extract it. Platform names: `linux-x86_64`, `linux-arm64`, `linux-musl-x86_64`, `linux-musl-arm64`, `macos-x86_64`, `macos-arm64`, `windows-x86_64`. The binary is named `vector.so` (Linux), `vector.dylib` (macOS) or `vector.dll` (Windows).

Either place it in this package's `bin/<platform>/` directory (the default lookup path), or anywhere else and reference it explicitly (see below).

### 2. Configure php.ini

PHP disables SQLite extension loading entirely while `sqlite3.extension_dir` is empty, and it **prefixes** the name given to `SQLite3::loadExtension()` with that directory. It must therefore point to the directory containing the binary:

```ini
sqlite3.extension_dir=/path/to/the/binary/directory
```

or per process: `php -d sqlite3.extension_dir=/path/to/the/binary/directory ...`

## Quick start

```php
use SqliteVector\Client;
use SqliteVector\Extension;
use SqliteVector\Vector;

$db = new SQLite3('app.db');

// Explicit path (its directory must match sqlite3.extension_dir),
// or Extension::load($db) to use the SQLITE_VECTOR_BINARY env var
// or the bundled bin/<platform>/ lookup.
Extension::load($db, '/path/to/vector.so');

$client = new Client($db);
$client->version(); // e.g. '1.2.0'
$client->backend(); // e.g. 'AVX512'

$db->exec('CREATE TABLE images (id INTEGER PRIMARY KEY, embedding BLOB, label TEXT)');

// Insert vectors packed straight from PHP arrays (float32 little-endian BLOBs).
$insert = $db->prepare('INSERT INTO images (embedding, label) VALUES (:embedding, :label)');
foreach ([[[1.0, 0.0, 0.0, 0.0], 'cat'], [[0.0, 1.0, 0.0, 0.0], 'dog']] as [$vector, $label]) {
    $insert->bindValue(':embedding', Vector::f32($vector), SQLITE3_BLOB);
    $insert->bindValue(':label', $label, SQLITE3_TEXT);
    $insert->execute();
    $insert->reset();
}

$client->init('images', 'embedding', ['type' => 'FLOAT32', 'dimension' => 4]);
$client->quantize('images', 'embedding');

// Top-k scan: pass k, or omit it for streaming mode (filter/limit in SQL yourself).
$rows = $client->scan('images', 'embedding', [1.0, 0.0, 0.0, 0.0], k: 2);
// [['id' => 1, 'embedding' => ..., 'label' => 'cat', 'distance' => 0.0], ...]
```

## API

### `SqliteVector\Vector`

Static packing helpers between PHP arrays and the BLOB formats the extension expects:

| Method | Format |
| --- | --- |
| `Vector::f32(array $values): string` / `Vector::f32ToArray(string $blob): array` | float32, little-endian |
| `Vector::i8(array $values): string` / `Vector::i8ToArray(string $blob): array` | signed int8 |
| `Vector::u8(array $values): string` / `Vector::u8ToArray(string $blob): array` | unsigned int8 |

All methods throw `InvalidArgumentException` on empty vectors, non-numeric values or out-of-range integers.

### `SqliteVector\Extension`

- `Extension::load(SQLite3 $db, ?string $path = null): void` — validates and loads the native binary; throws `RuntimeException` with an explicit message when the binary is missing, `sqlite3.extension_dir` is unset, or it does not match the binary's directory.
- `Extension::binaryPath(): string` — `SQLITE_VECTOR_BINARY` env override, otherwise `<package>/bin/<platform>/<binary>`.
- `Extension::platform(string $osFamily, string $machine): string` — upstream platform name (e.g. `linux-x86_64`).

### `SqliteVector\Client`

Thin, injection-safe wrapper over the extension's SQL functions (identifiers and options are validated against strict patterns):

- `version(): string`, `backend(): string`
- `init(string $table, string $column, array $options = []): void` — e.g. `['type' => 'FLOAT32', 'dimension' => 4, 'distance' => 'COSINE']`
- `quantize(string $table, string $column, array $options = []): void` — e.g. `['qtype' => 'TURBO', 'qbits' => 4]`
- `preload(string $table, string $column): void`
- `scan(string $table, string $column, array $queryVector, ?int $k = null): array` — returns rows as associative arrays with an added `distance` key, ordered by ascending distance; `k = null` streams every row.

See [upstream API.md](https://github.com/sqliteai/sqlite-vector/blob/main/API.md) for the full SQL function reference (`vector_as_f16`, `vector_quantize_memory`, `vector_full_scan`, ...), all usable directly through `$db`.

## Running the tests

```bash
composer install
composer test
```

Unit tests run anywhere. Integration tests run against the real native binary and are skipped unless configured:

```bash
SQLITE_VECTOR_TEST_BINARY=/path/to/vector.so \
php -d sqlite3.extension_dir=/path/to ./vendor/bin/pest
```

## License

Apache-2.0, same as upstream sqlite-vector. See [LICENSE.md](LICENSE.md).
