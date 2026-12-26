<?php

declare(strict_types=1);

namespace SqliteVector;

use InvalidArgumentException;

final class Vector
{
    public static function f32(array $values): string
    {
        self::assertNonEmpty($values);
        foreach ($values as $value) {
            if (!is_int($value) && !is_float($value)) {
                throw new InvalidArgumentException('Vector values must be ints or floats.');
            }
        }

        return pack('g*', ...array_values($values));
    }

    public static function f32ToArray(string $blob): array
    {
        if ($blob === '' || strlen($blob) % 4 !== 0) {
            throw new InvalidArgumentException('A float32 blob must be non-empty and its length a multiple of 4 bytes.');
        }

        return array_values(unpack('g*', $blob));
    }

    public static function i8(array $values): string
    {
        self::assertIntsInRange($values, -128, 127);

        return pack('c*', ...array_values($values));
    }

    public static function i8ToArray(string $blob): array
    {
        self::assertNonEmptyBlob($blob);

        return array_values(unpack('c*', $blob));
    }

    public static function u8(array $values): string
    {
        self::assertIntsInRange($values, 0, 255);

        return pack('C*', ...array_values($values));
    }

    public static function u8ToArray(string $blob): array
    {
        self::assertNonEmptyBlob($blob);

        return array_values(unpack('C*', $blob));
    }

    private static function assertNonEmpty(array $values): void
    {
        if ($values === []) {
            throw new InvalidArgumentException('A vector must contain at least one value.');
        }
    }

    private static function assertNonEmptyBlob(string $blob): void
    {
        if ($blob === '') {
            throw new InvalidArgumentException('A vector blob must not be empty.');
        }
    }

    private static function assertIntsInRange(array $values, int $min, int $max): void
    {
        self::assertNonEmpty($values);
        foreach ($values as $value) {
            if (!is_int($value) || $value < $min || $value > $max) {
                throw new InvalidArgumentException("Vector values must be integers between {$min} and {$max}.");
            }
        }
    }
}
