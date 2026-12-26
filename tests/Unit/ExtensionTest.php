<?php

use SqliteVector\Extension;

it('maps linux x86_64 to the upstream platform name', function () {
    expect(Extension::platform('Linux', 'x86_64'))->toBe('linux-x86_64');
});

it('maps linux arm64 machines', function () {
    expect(Extension::platform('Linux', 'aarch64'))->toBe('linux-arm64');
    expect(Extension::platform('Linux', 'arm64'))->toBe('linux-arm64');
});

it('maps macos platforms', function () {
    expect(Extension::platform('Darwin', 'arm64'))->toBe('macos-arm64');
    expect(Extension::platform('Darwin', 'x86_64'))->toBe('macos-x86_64');
});

it('maps windows x86_64 machines', function () {
    expect(Extension::platform('Windows', 'x86_64'))->toBe('windows-x86_64');
    expect(Extension::platform('Windows', 'AMD64'))->toBe('windows-x86_64');
});

it('rejects unsupported os families', function () {
    Extension::platform('BSD', 'x86_64');
})->throws(RuntimeException::class);

it('rejects unsupported machines', function () {
    Extension::platform('Linux', 'riscv64');
})->throws(RuntimeException::class);

it('returns the binary name for each os family', function () {
    expect(Extension::binaryName('Linux'))->toBe('vector.so');
    expect(Extension::binaryName('Darwin'))->toBe('vector.dylib');
    expect(Extension::binaryName('Windows'))->toBe('vector.dll');
});

it('rejects the binary name for unsupported os families', function () {
    Extension::binaryName('BSD');
})->throws(RuntimeException::class);

it('prefers the SQLITE_VECTOR_BINARY env override', function () {
    putenv('SQLITE_VECTOR_BINARY=/custom/vector.so');
    expect(Extension::binaryPath())->toBe('/custom/vector.so');
    putenv('SQLITE_VECTOR_BINARY');
});

it('defaults to the package bin directory for the current platform', function () {
    putenv('SQLITE_VECTOR_BINARY');
    $expected = dirname(__DIR__, 2) . '/bin/'
        . Extension::platform(PHP_OS_FAMILY, php_uname('m')) . '/'
        . Extension::binaryName(PHP_OS_FAMILY);
    expect(Extension::binaryPath())->toBe($expected);
});

it('rejects a missing binary file', function () {
    Extension::assertLoadable('/nonexistent/vector.so', '/tmp');
})->throws(RuntimeException::class, 'not found');

it('rejects loading when sqlite3.extension_dir is empty', function () {
    Extension::assertLoadable(__FILE__, '');
})->throws(RuntimeException::class, 'sqlite3.extension_dir');

it('rejects an extension_dir that does not match the binary directory', function () {
    Extension::assertLoadable(__FILE__, '/tmp');
})->throws(RuntimeException::class, 'sqlite3.extension_dir');

it('accepts a binary located inside the extension_dir', function () {
    $dir = sys_get_temp_dir() . '/sqlite-vector-test-' . uniqid();
    mkdir($dir);
    $file = $dir . '/vector.so';
    touch($file);

    Extension::assertLoadable($file, $dir);

    unlink($file);
    rmdir($dir);
    expect(true)->toBeTrue();
});
