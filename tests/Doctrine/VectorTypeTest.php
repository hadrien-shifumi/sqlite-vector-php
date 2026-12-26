<?php

use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use SqliteVector\Doctrine\VectorType;
use SqliteVector\Vector;

beforeEach(function () {
    $this->type = new VectorType();
    $this->platform = new SQLitePlatform();
});

it('declares a blob column', function () {
    expect($this->type->getSQLDeclaration([], $this->platform))->toBe('BLOB');
});

it('converts a php array to a float32 blob', function () {
    $blob = $this->type->convertToDatabaseValue([1.0, 0.0], $this->platform);
    expect(bin2hex($blob))->toBe('0000803f00000000');
});

it('converts a blob back to a php array', function () {
    expect($this->type->convertToPHPValue(Vector::f32([1.5, -2.25]), $this->platform))->toBe([1.5, -2.25]);
});

it('handles null values on both conversions', function () {
    expect($this->type->convertToDatabaseValue(null, $this->platform))->toBeNull();
    expect($this->type->convertToPHPValue(null, $this->platform))->toBeNull();
});

it('binds values as large objects', function () {
    expect($this->type->getBindingType())->toBe(ParameterType::LARGE_OBJECT);
});
