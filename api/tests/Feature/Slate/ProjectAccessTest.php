<?php

use App\Domain\Slate\Models\Project;

use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
| Who may do what with projects (P2-01, D3; P2-02, D2–D5; STANDARDS §3.4). Each refusal is "eligible
| in every way but one": the same company, the same project, a different role, project row,
| membership state or company.
*/

test('an owner, an admin and a member on the project see, create and change projects', function (string $role) {
    $company = makeCompany();
    $person = memberOf($company, $role);
    $project = makeProject($company, ['title' => 'Seen', 'people' => [$person]]);
    $headers = actingInCompany($person, $company);

    expect(getJson('/api/v1/projects', $headers)->assertOk()->collect('data')->pluck('title')->all())->toBe(['Seen']);
    getJson("/api/v1/projects/{$project->id}", $headers)->assertOk();
    postJson('/api/v1/projects', ['title' => 'Mine', 'format' => ['code' => 'film']], $headers)->assertCreated();
    patchJson("/api/v1/projects/{$project->id}", ['title' => 'Changed'], $headers)->assertOk();
})->with(['owner', 'admin', 'member']);

test('an external on no project sees an empty list, 404 for every project and 403 for create', function () {
    $company = makeCompany();
    $external = memberOf($company, 'external');
    $project = makeProject($company);
    $headers = actingInCompany($external, $company);

    expect(getJson('/api/v1/projects', $headers)->assertOk()->json('data'))->toBe([]);
    getJson("/api/v1/projects/{$project->id}", $headers)->assertNotFound()->assertJsonPath('error.code', 'not_found');
    patchJson("/api/v1/projects/{$project->id}", ['title' => 'X'], $headers)->assertNotFound();
    postJson("/api/v1/projects/{$project->id}/archive", [], $headers)->assertNotFound();
    postJson('/api/v1/projects', ['title' => 'X', 'format' => ['code' => 'film']], $headers)->assertForbidden();
});

test('a disabled member is refused at the company door', function () {
    $company = makeCompany();
    $disabled = memberOf($company, 'member', [], 'disabled');
    makeProject($company);

    getJson('/api/v1/projects', actingInCompany($disabled, $company))->assertForbidden()->assertJsonPath('error.code', 'company_access_denied');
});

test('a member cannot archive or restore; an owner and an admin can', function (string $role, int $status) {
    $company = makeCompany();
    $person = memberOf($company, $role);
    $live = makeProject($company, ['people' => [$person]]);
    $archived = makeProject($company, ['people' => [$person]]);
    inCompany($company, fn () => Project::query()->find($archived->id)?->delete());
    $headers = actingInCompany($person, $company);

    postJson("/api/v1/projects/{$live->id}/archive", [], $headers)->assertStatus($status);
    postJson("/api/v1/projects/{$archived->id}/restore", [], $headers)->assertStatus($status);
})->with([['owner', 200], ['admin', 200], ['member', 403]]);

test('same person, other company: the project is 404 with X-Company naming their other company', function () {
    $a = makeCompany();
    $b = makeCompany();
    $person = memberOf($a, 'owner');
    addMember($b, $person, 'owner');
    $projectOfA = makeProject($a);
    $headers = actingInCompany($person, $b);

    getJson("/api/v1/projects/{$projectOfA->id}", $headers)->assertNotFound();
    patchJson("/api/v1/projects/{$projectOfA->id}", ['title' => 'X'], $headers)->assertNotFound();
    postJson("/api/v1/projects/{$projectOfA->id}/archive", [], $headers)->assertNotFound();
    expect(getJson('/api/v1/projects', $headers)->json('data'))->toBe([])
        ->and(getJson("/api/v1/projects/{$projectOfA->id}", actingInCompany($person, $a))->assertOk()->json('data.id'))->toBe($projectOfA->id);
});

test('a malformed or unknown project id is 404', function (string $id) {
    $company = makeCompany();
    $member = memberOf($company);

    getJson("/api/v1/projects/$id", actingInCompany($member, $company))->assertNotFound();
})->with(['019a0000-0000-7000-8000-000000000000', 'not-a-uuid']);
