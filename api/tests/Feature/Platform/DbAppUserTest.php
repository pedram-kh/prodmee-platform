<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/*
| TD-100 (LEGACY-02 B3): `db:app-user` gives the application its own database user: rows of every
| table, read and written; nothing created, altered or dropped; the same on tables made later. Runs
| inside the test's transaction (roles are transactional in Postgres): nothing is left behind.
*/

const APP_USER = 'prodmee_test_app';

function privilege(string $sql): bool
{
    $row = DB::selectOne($sql);

    return is_object($row) && ($row->p ?? false) === true;
}

function sqlValue(string $sql): string
{
    $row = DB::selectOne($sql);

    return is_object($row) && is_scalar($row->v ?? null) ? (string) $row->v : '';
}

test('the application user reads and writes rows of every table, creates nothing, and gets later tables too', function () {
    config(['database.connections.pgsql.app_user_password' => str_repeat('s3cret-', 6)]);

    expect(Artisan::call('db:app-user', ['--username' => APP_USER]))->toBe(0);
    $out = Artisan::output();
    expect($out)->toContain('Application user '.APP_USER.': ready')->and(str_contains($out, 's3cret'))->toBeFalse();
    expect(privilege("select has_table_privilege('".APP_USER."', 'users', 'select, insert, update, delete') as p"))->toBeTrue()
        ->and(privilege("select has_table_privilege('".APP_USER."', 'users', 'truncate') as p"))->toBeFalse()
        ->and(privilege("select has_schema_privilege('".APP_USER."', 'public', 'create') as p"))->toBeFalse()
        ->and(privilege("select rolsuper or rolcreatedb or rolcreaterole as p from pg_roles where rolname = '".APP_USER."'"))->toBeFalse();

    // A table a later migration makes (as the master user) is the application's to use at once.
    DB::statement('create table td100_later (id int)');
    expect(privilege("select has_table_privilege('".APP_USER."', 'td100_later', 'insert') as p"))->toBeTrue();

    // Again: a rotation (the password set anew), same grants.
    config(['database.connections.pgsql.app_user_password' => str_repeat('n3w-', 10)]);
    expect(Artisan::call('db:app-user', ['--username' => APP_USER]))->toBe(0);
});

test('it refuses without a long password, a bad name, or as the application user itself', function () {
    config(['database.connections.pgsql.app_user_password' => 'short']);
    expect(Artisan::call('db:app-user', ['--username' => APP_USER]))->toBe(1)->and(Artisan::output())->toContain('DB_APP_PASSWORD');
    config(['database.connections.pgsql.app_user_password' => str_repeat('x', 40)]);
    expect(Artisan::call('db:app-user', ['--username' => 'Bad-Name']))->toBe(1);
    $me = sqlValue('select current_user as v');
    expect(Artisan::call('db:app-user', ['--username' => $me]))->toBe(1)->and(Artisan::output())->toContain('master user');
    expect(sqlValue("select count(*) as v from pg_roles where rolname = '".APP_USER."'"))->toBe('0');
});

test('db:counts prints every table with its row count and writes nothing', function () {
    makeCompany();
    $before = tableCounts();

    expect(Artisan::call('db:counts'))->toBe(0);
    $out = Artisan::output();

    expect($out)->toMatch('/companies\s+1\n/')->toMatch('/legacy_id_map\s+0\n/')->and(tableCounts())->toBe($before);
});
