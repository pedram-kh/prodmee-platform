<?php

use App\Domain\Content\Models\Offer;
use App\Domain\Content\Models\Story;
use App\Domain\Slate\Models\Project;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

use function Pest\Laravel\artisan;

/*
| P4 run 2 (Clearance Q1): two answers on one story at the same moment. Every deal write locks the
| story row first, then re-reads its offer `FOR UPDATE`. Two real processes on two real connections
| (the ConcurrentGreenlightTest pattern): connection 2 holds the story row while both workers start
| and queue on it; when it lets go, they race for real. Exactly one wins; the other is refused with a
| clear 409, and nothing half-done is left (one project, the loser paused or untouched).
| If this test is flaky or behaves differently in CI, stop and report; never loosen or skip it.
*/

beforeEach(function () {
    artisan('migrate:fresh', ['--force' => true]);
    config(['database.connections.pgsql_second' => config('database.connections.pgsql')]);
    // CH-012: the marketplace is behind `content.enabled` (off by default); this database is rebuilt
    // after each test, so the flag does not outlive it.
    contentOn();
});

afterEach(function () {
    $second = DB::connection('pgsql_second');
    while ($second->transactionLevel() > 0) {
        $second->rollBack();
    }
    DB::purge('pgsql_second');
    artisan('migrate:fresh', ['--force' => true]);
});

function startDealWorker(string ...$args): InvokedProcess
{
    return Process::path(base_path())
        ->env(['PRODMEE_ENVIRONMENT_FILE' => 'tests/environment.empty', 'APP_ENV' => 'testing'])
        ->timeout(30)
        ->start(['php', 'tests/Fixtures/deal-worker.php', ...$args]);
}

function dealWorkerResult(InvokedProcess $process): string
{
    $result = $process->wait();
    expect($result->exitCode())->toBe(0, $result->errorOutput());
    /** @var array{outcome: string} $decoded */
    $decoded = json_decode($result->output(), true);

    return $decoded['outcome'];
}

/** Waits until `$count` other sessions wait on a row lock in a statement naming `$table` (10 s at most). */
function waitUntilQueuedOn(string $table, int $count): void
{
    $deadline = microtime(true) + 10;
    while (microtime(true) < $deadline) {
        $waiting = DB::scalar("select count(*) from pg_stat_activity where wait_event_type = 'Lock' and datname = current_database() and query ilike ?", ["%{$table}%"]);
        if (is_numeric($waiting) && (int) $waiting >= $count) {
            return;
        }
        usleep(50_000);
    }
    throw new RuntimeException("{$count} workers never waited on a lock in {$table}.");
}

function holdStory(string $storyId): void
{
    $second = DB::connection('pgsql_second');
    $second->beginTransaction();
    $second->select('select id from stories where id = ? for update', [$storyId]);
}

test('two exclusive accepts on one story: one wins; the other is refused; one project; the loser paused', function () {
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $north = makeCompany(['name' => 'Northlight']);
    $a = makeOfferVia($story, $h);
    $b = makeOfferVia($story, actingInCompany(memberOf($north, 'owner'), $north));

    holdStory($story->id);
    $first = startDealWorker('accept', $a, $writer->id);
    $second = startDealWorker('accept', $b, $writer->id);
    waitUntilQueuedOn('stories', 2);
    DB::connection('pgsql_second')->commit();

    $outcomes = [dealWorkerResult($first), dealWorkerResult($second)];
    $statuses = [offerStatus($a, $acme), offerStatus($b, $north)];
    sort($outcomes);
    sort($statuses);
    expect($outcomes)->toBe(['done', 'offer_not_open'])
        ->and($statuses)->toBe(['accepted', 'frozen'])
        ->and(inCompany($acme, fn () => Project::query()->count()) + inCompany($north, fn () => Project::query()->count()))->toBe(1)
        ->and(Story::query()->find($story->id)?->status->value)->toBe('optioned');
});

test('an accept and a withdraw of the same offer: one wins; never a project for a withdrawn offer', function () {
    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $a = makeOfferVia($story, $h);

    holdStory($story->id);
    $accept = startDealWorker('accept', $a, $writer->id);
    $withdraw = startDealWorker('withdraw', $a, $acme->id, $owner->id);
    waitUntilQueuedOn('stories', 2);
    DB::connection('pgsql_second')->commit();

    $outcomes = ['accept' => dealWorkerResult($accept), 'withdraw' => dealWorkerResult($withdraw)];
    $status = offerStatus($a, $acme);
    $projects = inCompany($acme, fn () => Project::query()->count());
    expect(array_values($outcomes))->toContain('done')->toContain('offer_not_open')
        ->and($status === 'accepted' ? [$outcomes['accept'], $projects] : [$outcomes['withdraw'], $projects])
        ->toBe($status === 'accepted' ? ['done', 1] : ['done', 0])
        ->and(inCompany($acme, fn () => Offer::query()->findOrFail($a)->project_id !== null))->toBe($status === 'accepted');
});
