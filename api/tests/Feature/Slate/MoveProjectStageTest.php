<?php

use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Slate\Models\Project;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;

/*
| The stage move (P2-01, D4, P4 = A). Concurrency: tests/Feature/Concurrency/ConcurrentStageMoveTest.
*/

test('a move records one activity row with the from and to codes only', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $project = makeProject($company, ['people' => [$member], 'stage' => 'packaging']);

    postJson("/api/v1/projects/{$project->id}/stage", ['from' => 'packaging', 'to' => 'financing'], actingInCompany($member, $company))
        ->assertOk()->assertJsonPath('data.stage', 'financing');

    $row = inCompany($company, fn () => CompanyActivity::query()->sole());
    expect($row->event)->toBe('project.stage_changed')
        ->and($row->properties)->toEqual(['from' => 'packaging', 'to' => 'financing'])
        ->and($row->subject_type)->toBe('project')->and($row->subject_id)->toBe($project->id)
        ->and($row->actor_id)->toBe($member->id);
});

test('a move puts the card first in its new column', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $older = makeProject($company, ['people' => [$member], 'title' => 'Older', 'stage' => 'financing']);
    $moved = makeProject($company, ['people' => [$member], 'title' => 'Moved', 'stage' => 'packaging']);
    travel(1)->minutes();

    postJson("/api/v1/projects/{$moved->id}/stage", ['from' => 'packaging', 'to' => 'financing'], actingInCompany($member, $company))->assertOk();

    expect(getJson('/api/v1/projects?filter[stage]=financing', actingInCompany($member, $company))->collect('data')->pluck('title')->all())->toBe(['Moved', 'Older']);
});

test('a move from a stage the project is not in is 409 stage_conflict, and writes nothing', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $project = makeProject($company, ['people' => [$member], 'stage' => 'financing']);
    $before = inCompany($company, fn () => Project::query()->findOrFail($project->id)->stage_changed_at->toIso8601String());

    postJson("/api/v1/projects/{$project->id}/stage", ['from' => 'packaging', 'to' => 'production'], actingInCompany($member, $company))
        ->assertStatus(409)->assertJsonPath('error.code', 'stage_conflict');

    $after = inCompany($company, fn () => Project::query()->findOrFail($project->id));
    expect($after->stage)->toBe('financing')
        ->and($after->stage_changed_at->toIso8601String())->toBe($before)
        ->and(inCompany($company, fn () => CompanyActivity::query()->count()))->toBe(0);
});

test('the same move twice answers 200 both times and records one row', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $project = makeProject($company, ['people' => [$member], 'stage' => 'idea']);
    $headers = actingInCompany($member, $company);

    postJson("/api/v1/projects/{$project->id}/stage", ['from' => 'idea', 'to' => 'development'], $headers)->assertOk();
    postJson("/api/v1/projects/{$project->id}/stage", ['from' => 'idea', 'to' => 'development'], $headers)->assertOk()->assertJsonPath('data.stage', 'development');

    expect(inCompany($company, fn () => CompanyActivity::query()->count()))->toBe(1);
});

test('from equal to to, and unknown stages, are 422', function (array $body) {
    $company = makeCompany();
    $member = memberOf($company);
    $project = makeProject($company, ['people' => [$member]]);

    postJson("/api/v1/projects/{$project->id}/stage", $body, actingInCompany($member, $company))->assertStatus(422);
})->with([
    'same' => [['from' => 'idea', 'to' => 'idea']],
    'unknown to' => [['from' => 'idea', 'to' => 'archivado']],
    'old Spanish id' => [['from' => 'idea', 'to' => 'desarrollo']],
    'no from' => [['to' => 'development']],
]);

test('an archived project cannot be moved (409 project_archived)', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $project = makeProject($company, ['people' => [$member]]);
    inCompany($company, fn () => Project::query()->find($project->id)?->delete());

    postJson("/api/v1/projects/{$project->id}/stage", ['from' => 'idea', 'to' => 'development'], actingInCompany($member, $company))
        ->assertStatus(409)->assertJsonPath('error.code', 'project_archived');
});

test('an external and another company cannot move a project (404)', function () {
    $company = makeCompany();
    $other = makeCompany();
    $project = makeProject($company);

    foreach ([actingInCompany(memberOf($company, 'external'), $company), actingInCompany(memberOf($other, 'owner'), $other)] as $headers) {
        postJson("/api/v1/projects/{$project->id}/stage", ['from' => 'idea', 'to' => 'development'], $headers)->assertNotFound();
        app('auth')->forgetGuards();
    }
    expect(inCompany($company, fn () => Project::query()->findOrFail($project->id)->stage))->toBe('idea');
});
