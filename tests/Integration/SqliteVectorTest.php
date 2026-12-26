<?php

use SqliteVector\Client;
use SqliteVector\Extension;
use SqliteVector\Vector;

function seedImages(SQLite3 $db): void
{
    $db->exec('CREATE TABLE images (id INTEGER PRIMARY KEY, embedding BLOB, label TEXT)');
    $insert = $db->prepare('INSERT INTO images (embedding, label) VALUES (:embedding, :label)');
    $rows = [
        [[1.0, 0.0, 0.0, 0.0], 'cat'],
        [[0.0, 1.0, 0.0, 0.0], 'dog'],
        [[-1.0, 0.0, 0.0, 0.0], 'bird'],
    ];
    foreach ($rows as [$vector, $label]) {
        $insert->bindValue(':embedding', Vector::f32($vector), SQLITE3_BLOB);
        $insert->bindValue(':label', $label, SQLITE3_TEXT);
        $insert->execute();
        $insert->reset();
    }
}

beforeEach(function () {
    $binary = getenv('SQLITE_VECTOR_TEST_BINARY') ?: null;
    if ($binary === null) {
        $this->markTestSkipped('Set SQLITE_VECTOR_TEST_BINARY to the path of a vector.so binary to run integration tests.');
    }
    $this->db = new SQLite3(':memory:');
    Extension::load($this->db, $binary);
    $this->client = new Client($this->db);
});

it('reports the extension version and backend', function () {
    expect($this->client->version())->not->toBeEmpty();
    expect($this->client->backend())->not->toBeEmpty();
});

it('runs a full init, quantize and scan flow with php-packed vectors', function () {
    seedImages($this->db);
    $this->client->init('images', 'embedding', ['type' => 'FLOAT32', 'dimension' => 4]);
    $this->client->quantize('images', 'embedding');

    $rows = $this->client->scan('images', 'embedding', [1.0, 0.0, 0.0, 0.0], 2);

    expect($rows)->toHaveCount(2);
    expect($rows[0]['label'])->toBe('cat');
    expect((float) $rows[0]['distance'])->toBe(0.0);
    expect($rows[1]['label'])->toBe('dog');
});

it('streams every row when k is omitted', function () {
    seedImages($this->db);
    $this->client->init('images', 'embedding', ['type' => 'FLOAT32', 'dimension' => 4]);
    $this->client->quantize('images', 'embedding');

    $rows = $this->client->scan('images', 'embedding', [1.0, 0.0, 0.0, 0.0]);

    expect($rows)->toHaveCount(3);
    expect($rows[0]['label'])->toBe('cat');
});

it('finds the nearest neighbour for a quantized column', function () {
    seedImages($this->db);
    $this->client->init('images', 'embedding', ['type' => 'FLOAT32', 'dimension' => 4]);
    $this->client->quantize('images', 'embedding');

    $rows = $this->client->scan('images', 'embedding', [-1.0, 0.0, 0.0, 0.0], 1);

    expect($rows)->toHaveCount(1);
    expect($rows[0]['label'])->toBe('bird');
});
