<?php

use Illuminate\Support\Facades\DB;

// Guards architecture decision A11 / STANDARDS §4.2: tests run on Postgres, never SQLite.
test('tests run on postgres', function () {
    $connection = DB::connection();

    expect($connection->getDriverName())->toBe('pgsql')
        ->and($connection->getDatabaseName())->toBe('prodmee_test')
        ->and(DB::scalar('select version()'))->toBeString()->toContain('PostgreSQL 16');
});
