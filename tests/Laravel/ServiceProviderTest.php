<?php

use SqliteVector\Laravel\SQLiteVectorConnector;

it('registers the sqlite connector binding', function () {
    expect(app()->bound('db.connector.sqlite'))->toBeTrue();
    expect(app('db.connector.sqlite'))->toBeInstanceOf(SQLiteVectorConnector::class);
});

it('merges the package configuration', function () {
    expect(config('sqlite-vector'))->toBeArray()->toHaveKey('extension_path');
});

it('uses the configured extension path', function () {
    config()->set('sqlite-vector.extension_path', '/nonexistent/vector.so');
    app('db.connector.sqlite')->connect(['driver' => 'sqlite', 'database' => ':memory:']);
})->throws(RuntimeException::class, '/nonexistent/vector.so');
