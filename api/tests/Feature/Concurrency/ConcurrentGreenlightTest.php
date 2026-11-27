<?php

use App\Domain\Greenlight\Models\Greenlight;
use App\Domain\Greenlight\Models\GreenlightEvent;
use App\Domain\Greenlight\Models\GreenlightVote;
use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

use function Pest\Laravel\artisan;

/*
| Two people at once on one pipeline (P3-plan.md "Concurrency"): two votes, a vote as the stage
| closes, two closes. Each is decided by the database: every vote and close starts with one conditional
| UPDATE on the pipeline's exact (stage, round, status), which takes the row lock, so the second waits
| and then sees the first. Two real connections in two real processes, committed rows, no
| RefreshDatabase transaction (the ConcurrentStageMoveTest pattern). Connection 2 (this process) plays
| the other person inside an open transaction; tests/Fixtures/greenlight-worker.php runs the action.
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

function startGreenlightWorker(string $companyId, string $greenlightId, string $action, string $stage, int $round, string $actorId, string $value = 'yes'): InvokedProcess
{
    return Process::path(base_path())
        ->env(['PRODMEE_ENVIRONMENT_FILE' => 'tests/environment.empty', 'APP_ENV' => 'testing'])
        ->timeout(30)
        ->start(['php', 'tests/Fixtures/greenlight-worker.php', $companyId, $greenlightId, $action, $stage, (string) $round, $actorId, $value]);
}

/** Waits until the worker's first UPDATE is blocked on the pipeline's row lock (at most 10 s). */
function waitUntilPipelineBlocked(): void
{
    $deadline = microtime(true) + 10;
    while (microtime(true) < $deadline) {
        $waiting = DB::scalar("select count(*) from pg_stat_activity where wait_event_type = 'Lock' and datname = current_database() and query ilike 'update%greenlights%'");
        if (is_numeric($waiting) && (int) $waiting > 0) {
            return;
        }
        usleep(50_000);
    }
    throw new RuntimeException('The worker never waited on the row lock.');
}

function greenlightWorkerResult(InvokedProcess $process): string
{
    $result = $process->wait();
    expect($result->exitCode())->toBe(0, $result->errorOutput());
    /** @var array{outcome: string} $decoded */
    $decoded = json_decode($result->output(), true);

    return $decoded['outcome'];
}

/**
 * A committee of three at an open Committee vote, round 1, with A's yes stored.
 *
 * @return array{0: Company, 1: Greenlight, 2: User, 3: User, 4: User, 5: User}
 */
function committeeScene(): array
{
    $company = makeCompany();
    [$a, $b, $c] = [memberOf($company), memberOf($company), memberOf($company)];
    $admin = memberOf($company, 'admin');
    seat($company, $a, $b, $c);
    $gl = pipelineAt(makeProject($company), 'committee', votes: [[$a, 'yes']]);

    return [$company, $gl, $a, $b, $c, $admin];
}

/** Connection 2 casts a vote as the action does: the guard update, then the vote, in an open transaction. */
function secondVotes(Greenlight $gl, string $userId, string $value): void
{
    $second = DB::connection('pgsql_second');
    $second->beginTransaction();
    $second->update("update greenlights set updated_at = now() where id = ? and stage = 'committee' and round = 1 and status = 'open'", [$gl->id]);
    $second->insert("insert into greenlight_votes (id, company_id, greenlight_id, stage, round, user_id, value, created_at, updated_at) values (?, ?, ?, 'committee', 1, ?, ?, now(), now())", [(string) Str::uuid7(), $gl->company_id, $gl->id, $userId, $value]);
}

test('two votes at once: the last voter waits, sees the other vote, and the stage is decided exactly once (BR5)', function () {
    [$company, $gl, , $b, $c] = committeeScene();

    secondVotes($gl, $b->id, 'yes');
    $worker = startGreenlightWorker($company->id, $gl->id, 'vote', 'committee', 1, $c->id, 'no');
    waitUntilPipelineBlocked();
    DB::connection('pgsql_second')->commit();

    expect(greenlightWorkerResult($worker))->toBe('done')
        ->and(inCompany($company, fn () => Greenlight::query()->findOrFail($gl->id)->status))->toBe('greenlit')
        ->and(inCompany($company, fn () => GreenlightEvent::query()->where('greenlight_id', $gl->id)->pluck('event')->all()))->toBe(['greenlit'])
        ->and(inCompany($company, fn () => GreenlightEvent::query()->where('greenlight_id', $gl->id)->value('tally')))->toEqual(['yes' => 2, 'no' => 1, 'abstain' => 0, 'pool' => 3, 'closed_early' => false]);
});

test('a vote arriving as the stage closes: the close wins, the vote is refused and stored nowhere', function () {
    [$company, $gl, , , $c] = committeeScene();

    // An admin's close in flight: it holds the row and moves it out of the open round.
    $second = DB::connection('pgsql_second');
    $second->beginTransaction();
    $second->update("update greenlights set status = 'passed', dropped_at_stage = 'committee', decided_at = now(), updated_at = now() where id = ? and stage = 'committee' and round = 1 and status = 'open'", [$gl->id]);
    $worker = startGreenlightWorker($company->id, $gl->id, 'vote', 'committee', 1, $c->id);
    waitUntilPipelineBlocked();
    $second->commit();

    expect(greenlightWorkerResult($worker))->toBe('closed')
        ->and(inCompany($company, fn () => GreenlightVote::query()->where('greenlight_id', $gl->id)->where('user_id', $c->id)->count()))->toBe(0);
});

test('a close waiting on a vote counts that vote (BR4 and BR5)', function () {
    [$company, $gl, , $b, , $admin] = committeeScene();

    secondVotes($gl, $b->id, 'no');
    $worker = startGreenlightWorker($company->id, $gl->id, 'close', 'committee', 1, $admin->id);
    waitUntilPipelineBlocked();
    DB::connection('pgsql_second')->commit();

    // Two of three voted (a quorum), 1–1: not approved, and the tally names both votes.
    expect(greenlightWorkerResult($worker))->toBe('done')
        ->and(inCompany($company, fn () => Greenlight::query()->findOrFail($gl->id)->status))->toBe('passed')
        ->and(inCompany($company, fn () => GreenlightEvent::query()->where('greenlight_id', $gl->id)->value('tally')))->toEqual(['yes' => 1, 'no' => 1, 'abstain' => 0, 'pool' => 3, 'closed_early' => true]);
});

test('two people closing at once: the second finds it decided and writes nothing (BR4)', function () {
    [$company, $gl, , $b, , $admin] = committeeScene();
    inCompany($company, fn () => GreenlightVote::query()->create(['greenlight_id' => $gl->id, 'stage' => 'committee', 'round' => 1, 'user_id' => $b->id, 'value' => 'yes']));

    // The other admin's close in flight: greenlit.
    $second = DB::connection('pgsql_second');
    $second->beginTransaction();
    $second->update("update greenlights set status = 'greenlit', decided_at = now(), updated_at = now() where id = ? and stage = 'committee' and round = 1 and status = 'open'", [$gl->id]);
    $worker = startGreenlightWorker($company->id, $gl->id, 'close', 'committee', 1, $admin->id);
    waitUntilPipelineBlocked();
    $second->commit();

    expect(greenlightWorkerResult($worker))->toBe('closed')
        ->and(inCompany($company, fn () => GreenlightEvent::query()->where('greenlight_id', $gl->id)->count()))->toBe(0)
        ->and(inCompany($company, fn () => Greenlight::query()->findOrFail($gl->id)->status))->toBe('greenlit');
});
