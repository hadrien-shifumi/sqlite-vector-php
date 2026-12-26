# sqlite-vector-php

PHP binding for [sqlite-vector](https://github.com/sqliteai/sqlite-vector) — production-grade vector search inside SQLite.

PDO-first: pack PHP arrays as vector BLOBs, load the native extension on a `Pdo\Sqlite` connection, and run similarity scans through a small fluent API. All vector math stays inside the upstream C extension; this package only handles packing, loading and query building.

## Requirements

- PHP ^8.4 with `pdo_sqlite`
- The sqlite-vector native binary for your platform

> **Why PHP 8.4?** Loading a SQLite extension through PDO requires the `Pdo\Sqlite` driver-specific subclass introduced in PHP 8.4 (`Pdo\Sqlite::loadExtension()`). Plain `PDO` connections cannot load extensions at all. `PDO::connect('sqlite:...')` automatically returns a `Pdo\Sqlite` instance on PHP 8.4+.

## Installation

```bash
composer require hadrien-shifumi/sqlite-vector
```

### Download the native binary

Grab the archive for your platform from the [upstream releases](https://github.com/sqliteai/sqlite-vector/releases) (e.g. `vector-linux-x86_64-1.2.0.zip`) and extract it. Platform names: `linux-x86_64`, `linux-arm64`, `linux-musl-x86_64`, `linux-musl-arm64`, `macos-x86_64`, `macos-arm64`, `windows-x86_64`. The binary is named `vector.so` (Linux), `vector.dylib` (macOS) or `vector.dll` (Windows).

Either place it in this package's `bin/<platform>/` directory (the default lookup path), or anywhere else and reference it explicitly (see below). No `php.ini` configuration is needed.

## Quick start

```php
use SqliteVector\Client;
use SqliteVector\Extension;
use SqliteVector\Vector;

$pdo = PDO::connect('sqlite:app.db'); // returns a Pdo\Sqlite instance on PHP 8.4+

// Explicit path, or Extension::load($pdo) to use the SQLITE_VECTOR_BINARY
// env var or the bundled bin/<platform>/ lookup.
Extension::load($pdo, '/path/to/vector.so');

$client = new Client($pdo);
$client->version(); // e.g. '1.2.0'
$client->backend(); // e.g. 'AVX512'

$pdo->exec('CREATE TABLE images (id INTEGER PRIMARY KEY, embedding BLOB, label TEXT)');

// Insert vectors packed straight from PHP arrays (float32 little-endian BLOBs).
$insert = $pdo->prepare('INSERT INTO images (embedding, label) VALUES (:embedding, :label)');
foreach ([[[1.0, 0.0, 0.0, 0.0], 'cat'], [[0.0, 1.0, 0.0, 0.0], 'dog']] as [$vector, $label]) {
    $insert->bindValue(':embedding', Vector::f32($vector), PDO::PARAM_LOB);
    $insert->bindValue(':label', $label);
    $insert->execute();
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

- `Extension::load(PDO $pdo, ?string $path = null): void` — loads the native binary on a `Pdo\Sqlite` connection; throws `RuntimeException` with an explicit message when the connection is a plain `PDO`, when the binary is missing, or when loading fails.
- `Extension::binaryPath(): string` — `SQLITE_VECTOR_BINARY` env override, otherwise `<package>/bin/<platform>/<binary>`.
- `Extension::platform(string $osFamily, string $machine): string` — upstream platform name (e.g. `linux-x86_64`).

### `SqliteVector\Client`

Thin, injection-safe wrapper over the extension's SQL functions (identifiers and options are validated against strict patterns):

- `version(): string`, `backend(): string`
- `init(string $table, string $column, array $options = []): void` — e.g. `['type' => 'FLOAT32', 'dimension' => 4, 'distance' => 'COSINE']`
- `quantize(string $table, string $column, array $options = []): void` — e.g. `['qtype' => 'TURBO', 'qbits' => 4]`
- `preload(string $table, string $column): void`
- `scan(string $table, string $column, array $queryVector, ?int $k = null): array` — returns rows as associative arrays with an added `distance` key, ordered by ascending distance; `k = null` streams every row.

See [upstream API.md](https://github.com/sqliteai/sqlite-vector/blob/main/API.md) for the full SQL function reference (`vector_as_f16`, `vector_quantize_memory`, `vector_full_scan`, ...), all usable directly through `$pdo`.

## Laravel

On Laravel 12 the service provider is auto-discovered. Set the extension path and every SQLite connection loads the extension automatically:

```bash
# .env
SQLITE_VECTOR_BINARY=/path/to/vector.so
```

Or publish the configuration and set `extension_path` in `config/sqlite-vector.php`:

```bash
php artisan vendor:publish --tag=sqlite-vector-config
```

When no path is configured, connections are left untouched and the extension is simply not loaded. A configured but invalid path fails fast with an explicit `RuntimeException`.

### Eloquent cast

`SqliteVector\Laravel\AsVector` casts a `float32` vector column to a PHP array and back:

```php
use Illuminate\Database\Eloquent\Model;
use SqliteVector\Laravel\AsVector;

class Image extends Model
{
    protected function casts(): array
    {
        return ['embedding' => AsVector::class];
    }
}

$image = Image::create(['embedding' => [1.0, 0.0, 0.0, 0.0], 'label' => 'cat']);
$image->embedding; // [1.0, 0.0, 0.0, 0.0]
```

Combined with the client on the same connection:

```php
use Illuminate\Support\Facades\DB;
use SqliteVector\Client;

$client = new Client(DB::connection()->getPdo());
$client->init('images', 'embedding', ['type' => 'FLOAT32', 'dimension' => 4]);
$client->quantize('images', 'embedding');
$rows = $client->scan('images', 'embedding', [1.0, 0.0, 0.0, 0.0], k: 2);
```

## Symfony / Doctrine DBAL

Two building blocks, wired through standard Doctrine configuration (no bundle required):

- `SqliteVector\Doctrine\SQLiteVectorDriver`: a DBAL driver that loads the extension on connect **when a path is configured** (`extension_path` connection param or `SQLITE_VECTOR_BINARY` env); unconfigured connections are left untouched.
- `SqliteVector\Doctrine\VectorType`: a DBAL type (`vector`) converting PHP arrays to float32 BLOBs and back, bound as `LARGE_OBJECT`.

```yaml
# config/packages/doctrine.yaml
doctrine:
    dbal:
        types:
            vector: SqliteVector\Doctrine\VectorType
        connections:
            default:
                driver: pdo_sqlite
                driver_class: SqliteVector\Doctrine\SQLiteVectorDriver
                path: '%kernel.project_dir%/var/app.db'
```

```bash
# .env
SQLITE_VECTOR_BINARY=/path/to/vector.so
```

```php
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Image
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: 'vector', nullable: true)]
    private ?array $embedding = null;

    #[ORM\Column]
    private string $label;
}
```

Pure DBAL, without Symfony, works the same way:

```php
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Types\Type;
use SqliteVector\Doctrine\SQLiteVectorDriver;
use SqliteVector\Doctrine\VectorType;

Type::addType('vector', VectorType::class);

$conn = DriverManager::getConnection([
    'driverClass' => SQLiteVectorDriver::class,
    'path' => 'app.db',
    'extension_path' => '/path/to/vector.so',
]);

$conn->insert('images', ['embedding' => [1.0, 0.0, 0.0, 0.0], 'label' => 'cat'], ['embedding' => 'vector']);
```

## Running the tests

```bash
composer install
composer test
```

Unit tests run anywhere. Integration tests run against the real native binary and are skipped unless configured:

```bash
SQLITE_VECTOR_TEST_BINARY=/path/to/vector.so ./vendor/bin/pest
```

## License

Apache-2.0, same as upstream sqlite-vector. See [LICENSE.md](LICENSE.md).
