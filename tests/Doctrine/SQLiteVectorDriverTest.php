<?php

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Types\Type;
use SqliteVector\Client;
use SqliteVector\Doctrine\SQLiteVectorDriver;
use SqliteVector\Doctrine\VectorType;
use SqliteVector\Vector;

it('connects without loading the extension when no path is configured', function () {
    $driver = new SQLiteVectorDriver();
    $connection = $driver->connect(['memory' => true]);
    $pdo = $connection->getNativeConnection();

    expect($pdo)->toBeInstanceOf(Pdo\Sqlite::class);
    expect(fn () => $pdo->query('SELECT vector_version()'))->toThrow(PDOException::class);
});

it('loads the extension when a path is configured', function () {
    $driver = new SQLiteVectorDriver();
    $connection = $driver->connect([
        'memory' => true,
        'extension_path' => getenv('SQLITE_VECTOR_TEST_BINARY'),
    ]);
    $pdo = $connection->getNativeConnection();

    expect($pdo)->toBeInstanceOf(Pdo\Sqlite::class);
    expect($pdo->query('SELECT vector_version()')->fetchColumn())->not->toBeEmpty();
})->skip(!getenv('SQLITE_VECTOR_TEST_BINARY'), 'Set SQLITE_VECTOR_TEST_BINARY to run driver integration tests.');

it('serves vector search through a dbal connection with the vector type', function () {
    if (!Type::hasType('vector')) {
        Type::addType('vector', VectorType::class);
    }

    $conn = DriverManager::getConnection([
        'driverClass' => SQLiteVectorDriver::class,
        'memory' => true,
        'extension_path' => getenv('SQLITE_VECTOR_TEST_BINARY'),
    ]);

    $conn->executeStatement('CREATE TABLE images (id INTEGER PRIMARY KEY, embedding BLOB, label TEXT)');
    $conn->insert('images', ['embedding' => [1.0, 0.0, 0.0, 0.0], 'label' => 'cat'], ['embedding' => 'vector']);
    $conn->insert('images', ['embedding' => [0.0, 1.0, 0.0, 0.0], 'label' => 'dog'], ['embedding' => 'vector']);

    $raw = $conn->fetchOne('SELECT embedding FROM images WHERE label = ?', ['cat']);
    expect(bin2hex($raw))->toBe(bin2hex(Vector::f32([1.0, 0.0, 0.0, 0.0])));

    $client = new Client($conn->getNativeConnection());
    $client->init('images', 'embedding', ['type' => 'FLOAT32', 'dimension' => 4]);
    $client->quantize('images', 'embedding');

    $rows = $client->scan('images', 'embedding', [1.0, 0.0, 0.0, 0.0], 2);

    expect($rows)->toHaveCount(2);
    expect($rows[0]['label'])->toBe('cat');
    expect((float) $rows[0]['distance'])->toBe(0.0);
    expect($rows[1]['label'])->toBe('dog');
})->skip(!getenv('SQLITE_VECTOR_TEST_BINARY'), 'Set SQLITE_VECTOR_TEST_BINARY to run driver integration tests.');
