<?php

use App\Domain\Greenlight\Models\Greenlight;
use App\Domain\Greenlight\Models\GreenlightIntake;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\artisan;

/*
| CH-011 X8b: a cancel and an intake answer at the same moment. The cancel takes the pipeline's row and
| then the intake's row FOR UPDATE; the intake write takes the intake's row FOR UPDATE. Whichever holds
| the intake row first wins: the cancel finds the answer and refuses (409), or the intake write finds
| no pipeline (404). Never both: never a cancelled pipeline whose answer was accepted. Two real
| connections in two real processes (the ConcurrentGreenlightTest pattern; its worker and helpers).
| If this test is flaky or behaves differently in CI, stop and report; never loosen or skip it.
*/

beforeEach(function () {
    artisan('migrate:fresh', ['--force' => true]);
    config(['database.connections.pgsql_second' => config('database.connections.pgsql')]);
});

afterEach(function () {
    $second = DB::connection('pgsql_second');
    while ($second->transactionLevel() > 0) {
        $second->rollBack();
    }
    DB::purge('pgsql_second');
    artisan('migrate:fresh', ['--force' => true]);
});

/** Waits until the worker is blocked on a row lock in a statement on `$table` (at most 10 s). */
function waitUntilBlockedOn(string $table): void
{
    $deadline = microtime(true) + 10;
    while (microtime(true) < $deadline) {
        $waiting = DB::scalar("select count(*) from pg_stat_activity where wait_event_type = 'Lock' and datname = current_database() and query ilike ?", ["%{$table}%"]);
        if (is_numeric($waiting) && (int) $waiting > 0) {
            return;
        }
        usleep(50_000);
    }
    throw new RuntimeException("The worker never waited on a lock in {$table}.");
}

test('an intake answer in flight: the cancel waits, sees the answer and refuses; the answer stays', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $gl = pipelineAt(makeProject($company));

    // Connection 2: an intake write as the action does it, holding the intake row.
    $second = DB::connection('pgsql_second');
    $second->beginTransaction();
    $second->select('select id from greenlight_intake where greenlight_id = ? for update', [$gl->id]);
    $second->update("update greenlight_intake set fields = '{\"logline\":\"A ferry.\"}'::jsonb where greenlight_id = ?", [$gl->id]);
    $worker = startGreenlightWorker($company->id, $gl->id, 'cancel', 'submission', 1, $owner->id);
    waitUntilBlockedOn('greenlight_intake');
    $second->commit();

    expect(greenlightWorkerResult($worker))->toBe('not_cancellable')
        ->and(inCompany($company, fn () => Greenlight::query()->whereKey($gl->id)->exists()))->toBeTrue()
        ->and(inCompany($company, fn () => GreenlightIntake::query()->where('greenlight_id', $gl->id)->value('fields')))->toBe(['logline' => 'A ferry.']);
});

test('a cancel in flight: the intake write waits, then finds no pipeline (404) and writes nothing', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $gl = pipelineAt(makeProject($company));

    // Connection 2: the cancel as the action does it: both rows locked, then the conditional delete.
    $second = DB::connection('pgsql_second');
    $second->beginTransaction();
    $second->select("select id from greenlights where id = ? and stage = 'submission' and status = 'open' for update", [$gl->id]);
    $second->select('select id from greenlight_intake where greenlight_id = ? for update', [$gl->id]);
    $second->delete("delete from greenlights where id = ? and stage = 'submission' and status = 'open'", [$gl->id]);
    $worker = startGreenlightWorker($company->id, $gl->id, 'intake', 'submission', 1, $owner->id, 'A ferry.');
    waitUntilBlockedOn('greenlight_intake');
    $second->commit();

    expect(greenlightWorkerResult($worker))->toBe('gone')
        ->and(inCompany($company, fn () => Greenlight::query()->whereKey($gl->id)->exists()))->toBeFalse()
        ->and(inCompany($company, fn () => GreenlightIntake::query()->where('greenlight_id', $gl->id)->exists()))->toBeFalse();
});
