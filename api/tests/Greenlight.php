<?php

use App\Domain\Greenlight\Models\Greenlight;
use App\Domain\Greenlight\Models\GreenlightApprover;
use App\Domain\Greenlight\Models\GreenlightChecklistItem;
use App\Domain\Greenlight\Models\GreenlightIntake;
use App\Domain\Greenlight\Models\GreenlightQuadrantScore;
use App\Domain\Greenlight\Models\GreenlightVote;
use App\Domain\Identity\Models\User;
use App\Domain\Sicala\Conversations\ToolExecutor;
use App\Domain\Slate\Models\Project;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\getJson;
use function Pest\Laravel\json;

/*
| Greenlight test helpers (P3): a pipeline put straight into a state, as the actions would leave it,
| without activity rows or notifications; and the routes as a person.
*/

/**
 * The six required intake answers (I4).
 *
 * @return array<string, string>
 */
function completeIntake(): array
{
    return ['producers' => 'Ana Ruiz', 'director' => 'Leo Brand', 'writers' => 'Mia Park', 'prodco' => 'Gullio Films', 'genre' => 'Coastal noir', 'budget' => '$4.2M'];
}

/**
 * A pipeline at a stage. `approvers`: stage => people; `votes`: [person, value] at the current stage
 * and round.
 *
 * @param  array<string, list<User>>  $approvers
 * @param  list<array{0: User, 1: string}>  $votes
 * @param  array<string, string>|null  $intake
 */
function pipelineAt(Project $project, string $stage = 'submission', string $status = 'open', int $round = 1, array $approvers = [], array $votes = [], ?array $intake = null, bool $scored = false, int $answered = 0): Greenlight
{
    return inCompany($project->company_id, function () use ($project, $stage, $status, $round, $approvers, $votes, $intake, $scored, $answered) {
        $id = (string) Str::uuid7();
        DB::insert('insert into greenlights (id, company_id, project_id, stage, status, round, dropped_at_stage, created_at, updated_at) values (?, ?, ?, ?, ?, ?, ?, now(), now())', [
            $id, $project->company_id, $project->id, $stage, $status, $round, $status === 'passed' ? $stage : null,
        ]);
        $greenlight = Greenlight::query()->findOrFail($id);
        GreenlightIntake::query()->create(['greenlight_id' => $id, 'fields' => $intake ?? [], 'documents_provided' => []]);
        foreach ($approvers as $at => $people) {
            foreach ($people as $person) {
                GreenlightApprover::query()->create(['greenlight_id' => $id, 'stage' => $at, 'user_id' => $person->id]);
            }
        }
        foreach ($votes as [$person, $value]) {
            GreenlightVote::query()->create(['greenlight_id' => $id, 'stage' => $stage, 'round' => $round, 'user_id' => $person->id, 'value' => $value]);
        }
        if ($scored) {
            // P3 walk D1: one person's own score on each quadrant (an active member of the company).
            $scorer = memberOf(Company::query()->findOrFail($project->company_id));
            foreach (['creative', 'finance', 'production', 'business'] as $q) {
                GreenlightQuadrantScore::query()->create(['greenlight_id' => $id, 'quadrant' => $q, 'user_id' => $scorer->id, 'score' => 'ok']);
            }
        }
        for ($i = 1; $i <= $answered; $i++) {
            GreenlightChecklistItem::query()->create(['greenlight_id' => $id, 'item_no' => $i, 'received' => 'yes', 'result' => 'pass']);
        }

        return $greenlight;
    });
}

function freshPipeline(Greenlight $greenlight): Greenlight
{
    return inCompany($greenlight->company_id, fn () => Greenlight::query()->findOrFail($greenlight->id));
}

/**
 * @param  array<string, mixed>  $body
 * @return TestResponse<Response>
 */
function gl(string $method, Project $project, string $path, User $as, Company $company, array $body = []): TestResponse
{
    return json($method, "/api/v1/projects/{$project->id}/greenlight$path", $body, actingInCompany($as, $company));
}

/** @return TestResponse<Response> */
function glShow(Project $project, User $as, Company $company): TestResponse
{
    return getJson("/api/v1/projects/{$project->id}/greenlight", actingInCompany($as, $company));
}

/**
 * A list in a JSON response, typed for array functions.
 *
 * @param  TestResponse<Response>  $response
 * @return list<array<string, mixed>>
 */
function jsonRows(TestResponse $response, string $path): array
{
    $rows = $response->json($path);
    expect($rows)->toBeArray();

    /** @var list<array<string, mixed>> $rows */
    return $rows;
}

/* Sícala's greenlight tools as the model calls them (P3 Part B): the card, or the confirm. */

/**
 * @param  array<string, mixed>  $input
 * @return array{ok: bool, summary: array<string, string>, error: string}
 */
function glCard(User $user, Company $company, string $tool, array $input): array
{
    return asMemberOf($company, $user, function () use ($user, $company, $tool, $input): array {
        $context = toolContext($user, $company);
        $check = app(ToolExecutor::class)->check($tool, $input, $context);

        return $check['ok']
            ? ['ok' => true, 'summary' => $check['tool']->summary($check['arguments'], $context), 'error' => '']
            : ['ok' => false, 'summary' => [], 'error' => $check['error']];
    });
}

/**
 * @param  array<string, mixed>  $input
 * @return array<string, mixed>
 */
function glConfirm(User $user, Company $company, string $tool, array $input): array
{
    return asMemberOf($company, $user, function () use ($user, $company, $tool, $input): array {
        $context = toolContext($user, $company);
        $executor = app(ToolExecutor::class);
        $check = $executor->check($tool, $input, $context);

        return $check['ok'] ? $executor->run($check['tool'], $check['arguments'], $context) : $check;
    });
}

/** P3 "Concurrency" (and CH-011 X8b): a second process runs one greenlight action (tests/Fixtures/greenlight-worker.php). */
function startGreenlightWorker(string $companyId, string $greenlightId, string $action, string $stage, int $round, string $actorId, string $value = 'yes'): InvokedProcess
{
    return Process::path(base_path())
        ->env(['PRODMEE_ENVIRONMENT_FILE' => 'tests/environment.empty', 'APP_ENV' => 'testing'])
        ->timeout(30)
        ->start(['php', 'tests/Fixtures/greenlight-worker.php', $companyId, $greenlightId, $action, $stage, (string) $round, $actorId, $value]);
}

/** The worker's outcome, once it has finished (exit 0). */
function greenlightWorkerResult(InvokedProcess $process): string
{
    $result = $process->wait();
    expect($result->exitCode())->toBe(0, $result->errorOutput());
    /** @var array{outcome: string} $decoded */
    $decoded = json_decode($result->output(), true);

    return $decoded['outcome'];
}
