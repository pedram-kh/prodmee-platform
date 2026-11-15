<?php

use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectChecklistItem;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

use function Pest\Laravel\artisan;

/*
| C2 (P2-02 half 2): the grant is read again inside the partner write's transaction, FOR SHARE. The
| owner's removal (or a narrowed access) holds the partnership row FOR UPDATE in another connection;
| the partner's write, in a real second process, must wait for it and then see the committed state.
| Two real connections, committed rows, no RefreshDatabase transaction (the ConcurrentStageMoveTest
| pattern). If this test is flaky or behaves differently in CI, stop and report; never loosen it.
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

function startPartnerWorker(string $companyId, string $membershipId, string $userId, string $projectId, string $write): InvokedProcess
{
    return Process::path(base_path())
        ->env(['PRODMEE_ENVIRONMENT_FILE' => 'tests/environment.empty', 'APP_ENV' => 'testing'])
        ->timeout(30)
        ->start(['php', 'tests/Fixtures/partner-write-worker.php', $companyId, $membershipId, 'owner', $userId, $projectId, $write]);
}

/** Waits until the worker's FOR SHARE read waits on the partnership row (at most 10 s). */
function waitUntilGrantBlocked(): void
{
    $deadline = microtime(true) + 10;
    while (microtime(true) < $deadline) {
        $waiting = DB::scalar("select count(*) from pg_stat_activity where wait_event_type = 'Lock' and datname = current_database() and query ilike '%project_companies%for share%'");
        if (is_numeric($waiting) && (int) $waiting > 0) {
            return;
        }
        usleep(50_000);
    }
    throw new RuntimeException('The partner write never waited on the partnership row.');
}

/** @return array{outcome?: string} */
function partnerWorkerResult(InvokedProcess $process): array
{
    $result = $process->wait();
    expect($result->exitCode())->toBe(0, $result->errorOutput());
    /** @var array{outcome?: string} $decoded */
    $decoded = json_decode($result->output(), true);

    return $decoded;
}

test('the owner removes the partner while its write waits: the write is refused and writes nothing', function () {
    $acme = makeCompany();
    $beta = makeCompany();
    $bea = memberOf($beta, 'owner');
    $project = makeProject($acme, ['title' => 'The Border']);
    $row = makePartnership($project, $beta, 'edit');

    $second = DB::connection('pgsql_second');
    $second->beginTransaction();
    $second->selectOne('select id from project_companies where id = ? for update', [$row->id]);
    $second->update("update project_companies set status = 'removed', ended_by = 'owner', ended_at = now() where id = ?", [$row->id]);

    $worker = startPartnerWorker($beta->id, membershipOf($beta, $bea)->id, $bea->id, $project->id, 'title');
    waitUntilGrantBlocked();
    $second->commit();

    expect(partnerWorkerResult($worker))->toBe(['outcome' => 'not_found'])
        ->and(inCompany($acme, fn () => Project::query()->findOrFail($project->id)->title))->toBe('The Border')
        ->and(inCompany($acme, fn () => CompanyActivity::query()->where('event', 'project.updated')->count()))->toBe(0);
});

test('the owner narrows edit to read while a checklist tick waits: the tick is refused (403) and writes nothing', function () {
    $acme = makeCompany();
    $beta = makeCompany();
    $bea = memberOf($beta, 'owner');
    $project = makeProject($acme);
    $row = makePartnership($project, $beta, 'edit');

    $second = DB::connection('pgsql_second');
    $second->beginTransaction();
    $second->selectOne('select id from project_companies where id = ? for update', [$row->id]);
    $second->update("update project_companies set access = 'read' where id = ?", [$row->id]);

    $worker = startPartnerWorker($beta->id, membershipOf($beta, $bea)->id, $bea->id, $project->id, 'tick');
    waitUntilGrantBlocked();
    $second->commit();

    expect(partnerWorkerResult($worker))->toBe(['outcome' => 'forbidden'])
        ->and(inCompany($acme, fn () => ProjectChecklistItem::query()->where('project_id', $project->id)->count()))->toBe(0);
});
