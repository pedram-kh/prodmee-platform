<?php

use App\Domain\Tenancy\Models\Membership;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\artisan;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\withoutExceptionHandling;

/*
| The last-owner guard serialises owner-affecting changes per company with a row lock on the
| company (P1-02, inventory P-10, P8 = A). A single connection cannot show that, so this file uses
| two real connections and committed rows: it does NOT run inside RefreshDatabase's transaction.
| It rebuilds the schema (migrate:fresh) before and after each test. Since P1-05 it cannot
| truncate: the activity tables refuse TRUNCATE (append-only triggers), and a truncate cascading
| from users or companies reaches them. Dropping and recreating tables is DDL, which the triggers
| do not govern; nothing here uses the superuser bypass.
|
| Connection 2 holds the company row lock in an open transaction, standing for another guarded
| change in flight. Connection 1's guarded demotion must wait on that lock: with lock_timeout = 1s
| it fails with SQLSTATE 55P03 after about a second, and nothing changes. Ruling C4: if this test
| is flaky or behaves differently in CI, stop and report; never loosen or skip it.
*/

function truncateForLockTest(): void
{
    artisan('migrate:fresh', ['--force' => true]);
}

beforeEach(function () {
    artisan('migrate', ['--force' => true]);
    truncateForLockTest();
    config(['database.connections.pgsql_second' => config('database.connections.pgsql')]);
});

afterEach(function () {
    $second = DB::connection('pgsql_second');
    while ($second->transactionLevel() > 0) {
        $second->rollBack();
    }
    DB::purge('pgsql_second');
    DB::statement('set lock_timeout = 0');
    truncateForLockTest();
});

test('two connections changing owners at once are serialised by the company row lock', function () {
    $company = makeCompany();
    $actor = memberOf($company, 'owner');
    $target = memberOf($company, 'owner');
    $targetId = inCompany($company, fn () => Membership::query()->where('user_id', $target->id)->firstOrFail()->id);
    $headers = actingInCompany($actor, $company);

    // Connection 2: another owner-affecting change holds the company lock.
    $second = DB::connection('pgsql_second');
    $second->beginTransaction();
    $second->select('select id from companies where id = ? for update', [$company->id]);

    // Connection 1 (the API): must wait for that lock, not read around it.
    DB::statement("set lock_timeout = '1s'");
    withoutExceptionHandling();
    $started = microtime(true);
    $error = null;
    try {
        patchJson("/api/v1/company/members/{$targetId}", ['role' => 'member'], $headers);
    } catch (QueryException $e) {
        $error = $e;
    }
    $waited = microtime(true) - $started;
    $second->rollBack();

    expect($error)->toBeInstanceOf(QueryException::class)
        ->and($error?->getCode())->toBe('55P03')
        ->and($waited)->toBeGreaterThan(0.9);
    expect(inCompany($company, fn () => Membership::query()->findOrFail($targetId)->role->value))->toBe('owner');

    // Control: once the other transaction has ended, the same change goes through.
    patchJson("/api/v1/company/members/{$targetId}", ['role' => 'member'], actingInCompany($actor, $company))->assertOk();
    expect(inCompany($company, fn () => Membership::query()->findOrFail($targetId)->role->value))->toBe('member');
});

test('leaving waits for the company row lock: the last-owner check is never read around a change in flight (TD-022)', function () {
    $company = makeCompany();
    memberOf($company, 'owner');
    $leaver = memberOf($company, 'owner');
    $headers = actingInCompany($leaver, $company);

    $second = DB::connection('pgsql_second');
    $second->beginTransaction();
    $second->select('select id from companies where id = ? for update', [$company->id]);

    DB::statement("set lock_timeout = '1s'");
    withoutExceptionHandling();
    $error = null;
    try {
        Pest\Laravel\postJson('/api/v1/company/leave', [], $headers);
    } catch (QueryException $e) {
        $error = $e;
    }

    expect($error?->getCode())->toBe('55P03')
        ->and(inCompany($company, fn () => Membership::query()->where('user_id', $leaver->id)->exists()))->toBeTrue();
});
