<?php

use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Slate\Models\Project;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/*
| CH-007 F2 (Pedram 2026-11-30): the board's Archived column. Dragging a card in archives it (the
| archive endpoint, unchanged); dragging it out onto a stage restores it there: restore takes an
| optional stage, in one transaction with the move. The existing rules decide who may (owners and
| admins, ProjectPolicy archive/restore).
*/

/** @return list<string> event codes recorded in the company, oldest first */
function archiveEvents(string $companyId): array
{
    return array_values(array_map(textOf(...), inCompany($companyId, fn () => CompanyActivity::query()->orderBy('created_at')->orderBy('id')->pluck('event')->all())));
}

test('restoring onto a stage puts the project there; the restore and the move are both recorded', function () {
    $company = makeCompany();
    $admin = memberOf($company, 'admin');
    $project = makeProject($company, ['stage' => 'financing']);
    $headers = actingInCompany($admin, $company);
    postJson("/api/v1/projects/{$project->id}/archive", [], $headers)->assertOk();

    postJson("/api/v1/projects/{$project->id}/restore", ['stage' => 'production'], $headers)->assertOk()
        ->assertJsonPath('data.archivedAt', null)->assertJsonPath('data.stage', 'production');
    expect(archiveEvents($company->id))->toBe(['project.archived', 'project.restored', 'project.stage_changed']);
});

test('restoring onto the stage it had, or without a stage, only restores', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $headers = actingInCompany($owner, $company);
    foreach ([['stage' => 'idea'], []] as $body) {
        $project = makeProject($company, ['stage' => 'idea']);
        postJson("/api/v1/projects/{$project->id}/archive", [], $headers)->assertOk();
        postJson("/api/v1/projects/{$project->id}/restore", $body, $headers)->assertOk()->assertJsonPath('data.stage', 'idea');
    }
    expect(archiveEvents($company->id))->toBe(['project.archived', 'project.restored', 'project.archived', 'project.restored']);
});

test('a live project is not moved by restore; an unknown stage is refused', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $headers = actingInCompany($owner, $company);
    $project = makeProject($company, ['stage' => 'idea']);

    postJson("/api/v1/projects/{$project->id}/restore", ['stage' => 'production'], $headers)->assertOk()->assertJsonPath('data.stage', 'idea');
    postJson("/api/v1/projects/{$project->id}/restore", ['stage' => 'archived'], $headers)->assertStatus(422);
    expect(archiveEvents($company->id))->toBe([]);
});

test('a member or an external may not archive or restore, onto a stage or not; nothing changes', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $external = memberOf($company, 'external');
    $project = makeProject($company, ['stage' => 'idea', 'people' => [$member, $external]]);
    inCompany($company, fn () => Project::query()->find($project->id)?->delete());

    foreach ([$member, $external] as $who) {
        postJson("/api/v1/projects/{$project->id}/restore", ['stage' => 'production'], actingInCompany($who, $company))->assertForbidden();
        postJson("/api/v1/projects/{$project->id}/archive", [], actingInCompany($who, $company))->assertForbidden();
    }
    $owner = memberOf($company, 'owner');
    getJson("/api/v1/projects/{$project->id}", actingInCompany($owner, $company))->assertJsonPath('data.stage', 'idea')->assertJsonPath('data.archivedAt', fn ($v) => $v !== null);
    expect(archiveEvents($company->id))->toBe([]);
});

test('a card says whether you may drag it into or out of the Archived column: owners and admins of its company only', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $member = memberOf($company);
    $live = makeProject($company, ['people' => [$member]]);
    $gone = makeProject($company, ['people' => [$member]]);
    inCompany($company, fn () => Project::query()->find($gone->id)?->delete());

    $cards = fn (User $who, string $query = '') => collect((array) getJson('/api/v1/projects'.$query, actingInCompany($who, $company))->json('data'))->pluck('canArchive', 'id')->all();
    expect($cards($owner))->toBe([$live->id => true])
        ->and($cards($owner, '?filter[archived]=only'))->toBe([$gone->id => true])
        ->and($cards($member))->toBe([$live->id => false]);
});

test('withTotal counts what the filters match: the board\'s Archived count, without its cards', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $member = memberOf($company);
    foreach (range(1, 3) as $n) {
        $p = makeProject($company, ['title' => "Gone {$n}", 'people' => $n === 1 ? [$member] : []]);
        inCompany($company, fn () => Project::query()->find($p->id)?->delete());
    }
    makeProject($company, ['title' => 'Live']);

    $owners = getJson('/api/v1/projects?filter[archived]=only&limit=1&withTotal=1', actingInCompany($owner, $company))->assertOk();
    expect($owners->json('meta.total'))->toBe(3)->and(count((array) $owners->json('data')))->toBe(1)
        ->and(getJson('/api/v1/projects?filter[archived]=only&withTotal=1&filter[q]=Gone 2', actingInCompany($owner, $company))->json('meta.total'))->toBe(1)
        // A member counts only the archived projects they are on.
        ->and(getJson('/api/v1/projects?filter[archived]=only&limit=1&withTotal=1', actingInCompany($member, $company))->json('meta.total'))->toBe(1)
        ->and(getJson('/api/v1/projects', actingInCompany($owner, $company))->json('meta'))->not->toHaveKey('total')
        // As the generated web client sends it (found by the e2e: "true" was refused by `boolean`).
        ->and(getJson('/api/v1/projects?filter[archived]=only&limit=1&withTotal=true', actingInCompany($owner, $company))->assertOk()->json('meta.total'))->toBe(3)
        ->and(getJson('/api/v1/projects?withTotal=false', actingInCompany($owner, $company))->assertOk()->json('meta'))->not->toHaveKey('total');
});
