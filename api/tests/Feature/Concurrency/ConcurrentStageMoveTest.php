<?php

use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Slate\Models\Project;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

use function Pest\Laravel\artisan;

/*
| Two people move the same card at once (P2-01, D4, P4 = A). The rule is enforced by the database,
| not by PHP (the P1-01 trap), so it is tested with two real connections in two real processes,
| committed rows, and no RefreshDatabase transaction (the OwnerLockTest pattern; the schema is
| rebuilt with migrate:fresh because the activity tables refuse TRUNCATE).
|
| This process (connection 2) makes a competing change and holds the project's row lock in an open
| transaction. A second process (tests/Fixtures/stage-move-worker.php) runs MoveProjectStage: its
| UPDATE must wait for that lock and then re-check `stage = from` against the committed row.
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

function startMoveWorker(string $companyId, string $projectId, string $from, string $to, string $actorId): InvokedProcess
{
    return Process::path(base_path())
        ->env(['PRODMEE_ENVIRONMENT_FILE' => 'tests/environment.empty', 'APP_ENV' => 'testing'])
        ->timeout(30)
        ->start(['php', 'tests/Fixtures/stage-move-worker.php', $companyId, $projectId, $from, $to, $actorId]);
}

/** Waits until the worker's UPDATE is blocked on a lock held by connection 2 (at most 10 s). */
function waitUntilBlocked(): void
{
    $deadline = microtime(true) + 10;
    while (microtime(true) < $deadline) {
        $waiting = DB::scalar("select count(*) from pg_stat_activity where wait_event_type = 'Lock' and datname = current_database() and query ilike 'update%projects%'");
        if (is_numeric($waiting) && (int) $waiting > 0) {
            return;
        }
        usleep(50_000);
    }
    throw new RuntimeException('The worker never waited on the row lock.');
}

/** @return array{outcome?: string} */
function workerResult(InvokedProcess $process): array
{
    $result = $process->wait();
    expect($result->exitCode())->toBe(0, $result->errorOutput());
    /** @var array{outcome?: string} $decoded */
    $decoded = json_decode($result->output(), true);

    return $decoded;
}

test('two moves of one card from the same stage at once: the first wins, the second is a conflict and records nothing', function () {
    $company = makeCompany();
    $actor = memberOf($company);
    $project = makeProject($company, ['stage' => 'packaging']);

    // Someone else's move, Packaging → Financing, in flight: it holds the row.
    $second = DB::connection('pgsql_second');
    $second->beginTransaction();
    $second->update("update projects set stage = 'financing', stage_changed_at = now() where id = ? and stage = 'packaging'", [$project->id]);

    // Our move, from the Packaging we saw, to Production: it must wait for that row.
    $worker = startMoveWorker($company->id, $project->id, 'packaging', 'production', $actor->id);
    waitUntilBlocked();
    $second->commit();

    expect(workerResult($worker))->toBe(['outcome' => 'conflict'])
        ->and(inCompany($company, fn () => Project::query()->findOrFail($project->id)->stage))->toBe('financing')
        ->and(inCompany($company, fn () => CompanyActivity::query()->where('event', 'project.stage_changed')->count()))->toBe(0);
});

test('a move waiting on the row lock goes through when the stage it saw is still the stage', function () {
    $company = makeCompany();
    $actor = memberOf($company);
    $project = makeProject($company, ['stage' => 'packaging']);

    // Someone else edits the title: the row is locked, the stage does not change.
    $second = DB::connection('pgsql_second');
    $second->beginTransaction();
    $second->update("update projects set title = 'Retitled' where id = ?", [$project->id]);

    $worker = startMoveWorker($company->id, $project->id, 'packaging', 'production', $actor->id);
    waitUntilBlocked();
    $second->commit();

    expect(workerResult($worker))->toBe(['outcome' => 'moved']);
    $row = inCompany($company, fn () => CompanyActivity::query()->where('event', 'project.stage_changed')->sole());
    expect(true)->toBeTrue()
        ->and(inCompany($company, fn () => Project::query()->findOrFail($project->id)->only(['stage', 'title'])))->toBe(['stage' => 'production', 'title' => 'Retitled'])
        ->and($row->properties)->toEqual(['from' => 'packaging', 'to' => 'production'])
        ->and($row->actor_id)->toBe($actor->id);
});
