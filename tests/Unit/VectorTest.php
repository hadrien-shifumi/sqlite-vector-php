<?php

use SqliteVector\Vector;

it('packs float32 values as little-endian bytes', function () {
    expect(bin2hex(Vector::f32([1.0, 0.0])))->toBe('0000803f00000000');
});

it('round-trips float32 vectors', function () {
    $values = [1.5, -2.25, 0.0, 42.0];
    expect(Vector::f32ToArray(Vector::f32($values)))->toBe($values);
});

it('accepts integers in float32 vectors', function () {
    expect(Vector::f32ToArray(Vector::f32([1, 2, 3])))->toBe([1.0, 2.0, 3.0]);
});

it('rejects an empty float32 vector', function () {
    Vector::f32([]);
})->throws(InvalidArgumentException::class);

it('rejects non-numeric float32 values', function () {
    Vector::f32([1.0, 'abc']);
})->throws(InvalidArgumentException::class);

it('rejects an empty blob when unpacking float32', function () {
    Vector::f32ToArray('');
})->throws(InvalidArgumentException::class);

it('rejects a blob whose length is not a multiple of 4 bytes', function () {
    Vector::f32ToArray("\x00\x00");
})->throws(InvalidArgumentException::class);

it('packs signed int8 values', function () {
    expect(bin2hex(Vector::i8([-1, 0, 1, -128, 127])))->toBe('ff0001807f');
});

it('round-trips int8 vectors', function () {
    $values = [-128, -1, 0, 1, 127];
    expect(Vector::i8ToArray(Vector::i8($values)))->toBe($values);
});

it('rejects int8 values above the range', function () {
    Vector::i8([128]);
})->throws(InvalidArgumentException::class);

it('rejects int8 values below the range', function () {
    Vector::i8([-129]);
})->throws(InvalidArgumentException::class);

it('rejects an empty int8 vector', function () {
    Vector::i8([]);
})->throws(InvalidArgumentException::class);

it('packs unsigned int8 values', function () {
    expect(bin2hex(Vector::u8([0, 1, 127, 255])))->toBe('00017fff');
});

it('round-trips uint8 vectors', function () {
    $values = [0, 1, 127, 128, 255];
    expect(Vector::u8ToArray(Vector::u8($values)))->toBe($values);
});

it('rejects uint8 values above the range', function () {
    Vector::u8([256]);
})->throws(InvalidArgumentException::class);

it('rejects negative uint8 values', function () {
    Vector::u8([-1]);
})->throws(InvalidArgumentException::class);
