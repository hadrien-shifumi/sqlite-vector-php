<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SqliteVector\Vector;
use Tests\Laravel\Fixtures\LaravelVectorItem;
use SqliteVector\Laravel\VectorCast;

it('casts a php array to a float32 blob on set', function () {
    $cast = new VectorCast();
    $blob = $cast->set(new LaravelVectorItem(), 'embedding', [1.0, 0.0], []);
    expect(bin2hex($blob))->toBe('0000803f00000000');
});

it('casts a blob back to a php array on get', function () {
    $cast = new VectorCast();
    expect($cast->get(new LaravelVectorItem(), 'embedding', Vector::f32([1.5, -2.25]), []))->toBe([1.5, -2.25]);
});

it('handles null values on get and set', function () {
    $cast = new VectorCast();
    $model = new LaravelVectorItem();
    expect($cast->get($model, 'embedding', null, []))->toBeNull();
    expect($cast->set($model, 'embedding', null, []))->toBeNull();
});

it('round-trips a vector attribute through eloquent', function () {
    Schema::create('laravel_vector_items', function ($table) {
        $table->id();
        $table->binary('embedding')->nullable();
        $table->string('label')->nullable();
    });

    LaravelVectorItem::create(['embedding' => [1.0, 2.0, 3.0], 'label' => 'cat']);

    $raw = DB::table('laravel_vector_items')->first();
    expect(bin2hex($raw->embedding))->toBe(bin2hex(Vector::f32([1.0, 2.0, 3.0])));

    $fresh = LaravelVectorItem::query()->first();
    expect($fresh->embedding)->toBe([1.0, 2.0, 3.0]);
    expect($fresh->label)->toBe('cat');
});
