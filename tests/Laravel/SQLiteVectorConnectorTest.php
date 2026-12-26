<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SqliteVector\Client;
use SqliteVector\Laravel\SQLiteVectorConnector;
use SqliteVector\Vector;
use Tests\Laravel\Fixtures\LaravelVectorItem;

it('loads the extension on connections created by the connector', function () {
    $connector = new SQLiteVectorConnector(getenv('SQLITE_VECTOR_TEST_BINARY'));
    $pdo = $connector->connect(['driver' => 'sqlite', 'database' => ':memory:']);

    expect($pdo)->toBeInstanceOf(Pdo\Sqlite::class);
    expect($pdo->query('SELECT vector_version()')->fetchColumn())->not->toBeEmpty();
})->skip(!getenv('SQLITE_VECTOR_TEST_BINARY'), 'Set SQLITE_VECTOR_TEST_BINARY to run connector integration tests.');

it('leaves the connection untouched when no extension path is configured', function () {
    $connector = new SQLiteVectorConnector();
    $pdo = $connector->connect(['driver' => 'sqlite', 'database' => ':memory:']);

    expect($pdo)->toBeInstanceOf(Pdo\Sqlite::class);
    expect(fn () => $pdo->query('SELECT vector_version()'))->toThrow(PDOException::class);
});

it('serves vector search through the laravel db facade', function () {
    config()->set('sqlite-vector.extension_path', getenv('SQLITE_VECTOR_TEST_BINARY'));
    DB::purge('sqlite');

    Schema::create('images', function ($table) {
        $table->id();
        $table->binary('embedding');
        $table->string('label');
    });

    $insert = DB::connection()->getPdo()->prepare('INSERT INTO images (embedding, label) VALUES (:e, :l)');
    foreach ([[[1.0, 0.0, 0.0, 0.0], 'cat'], [[0.0, 1.0, 0.0, 0.0], 'dog']] as [$vector, $label]) {
        $insert->bindValue(':e', Vector::f32($vector), PDO::PARAM_LOB);
        $insert->bindValue(':l', $label);
        $insert->execute();
    }

    $client = new Client(DB::connection()->getPdo());
    $client->init('images', 'embedding', ['type' => 'FLOAT32', 'dimension' => 4]);
    $client->quantize('images', 'embedding');

    $rows = $client->scan('images', 'embedding', [1.0, 0.0, 0.0, 0.0], 2);

    expect($rows)->toHaveCount(2);
    expect($rows[0]['label'])->toBe('cat');
    expect((float) $rows[0]['distance'])->toBe(0.0);
    expect($rows[1]['label'])->toBe('dog');
})->skip(!getenv('SQLITE_VECTOR_TEST_BINARY'), 'Set SQLITE_VECTOR_TEST_BINARY to run connector integration tests.');

it('finds vectors inserted through the eloquent cast', function () {
    config()->set('sqlite-vector.extension_path', getenv('SQLITE_VECTOR_TEST_BINARY'));
    DB::purge('sqlite');

    Schema::create('laravel_vector_items', function ($table) {
        $table->id();
        $table->binary('embedding')->nullable();
        $table->string('label')->nullable();
    });

    LaravelVectorItem::create(['embedding' => [1.0, 0.0, 0.0, 0.0], 'label' => 'cat']);
    LaravelVectorItem::create(['embedding' => [0.0, 1.0, 0.0, 0.0], 'label' => 'dog']);

    $client = new Client(DB::connection()->getPdo());
    $client->init('laravel_vector_items', 'embedding', ['type' => 'FLOAT32', 'dimension' => 4]);
    $client->quantize('laravel_vector_items', 'embedding');

    $rows = $client->scan('laravel_vector_items', 'embedding', [1.0, 0.0, 0.0, 0.0], 2);

    expect($rows)->toHaveCount(2);
    expect($rows[0]['label'])->toBe('cat');
})->skip(!getenv('SQLITE_VECTOR_TEST_BINARY'), 'Set SQLITE_VECTOR_TEST_BINARY to run connector integration tests.');
