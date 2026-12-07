<?php

use Illuminate\Support\Facades\DB;

test('application runs in the testing environment', function () {
    expect(app()->environment())->toBe('testing');
});

test('testing uses sqlite in-memory database', function () {
    expect(config('database.default'))->toBe('sqlite')
        ->and(config('database.connections.sqlite.database'))->toBe(':memory:')
        ->and(DB::connection()->getDriverName())->toBe('sqlite')
        ->and(DB::connection()->getDatabaseName())->toBe(':memory:');
});

test('testing database does not use an external database url', function () {
    expect(
        blank(config('database.connections.sqlite.url'))
    )->toBeTrue();
});

test('testing uses isolated cache and session drivers', function () {
    expect(config('cache.default'))->toBe('array')
        ->and(config('session.driver'))->toBe('array');
});
