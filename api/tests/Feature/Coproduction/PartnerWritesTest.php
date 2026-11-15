<?php

use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectChecklistItem;
use App\Domain\Slate\Models\ProjectComment;
use App\Domain\Slate\Models\ProjectLink;
use App\Domain\Tenancy\Models\Company;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

/*
| A partner's writes (P2-02 half 2, D8, D11, P11, P13, C1, C5, C10): through setter S7 after the
| grant is re-read, recorded in the owner's log with the partner company; a read grant writes nothing.
*/

/** @return array{acme: Company, beta: Company, project: Project, ana: User, bea: User, headers: array<string, string>} */
function partnerWithGrant(string $access): array
{
    $acme = makeCompany(['name' => 'Acme']);
    $beta = makeCompany(['name' => 'Beta Studio']);
    $ana = memberOf($acme, 'owner');
    $bea = memberOf($beta, 'owner');
    $project = makeProject($acme, ['title' => 'The Border', 'stage' => 'packaging', 'notes' => 'Secret note', 'origin' => 'external', 'people' => [$ana]]);
    makePartnership($project, $beta, $access);

    return ['acme' => $acme, 'beta' => $beta, 'project' => $project, 'ana' => $ana, 'bea' => $bea, 'headers' => actingInCompany($bea, $beta)];
}

/** @return list<array{event: string, actor_id: string|null, properties: mixed}> */
function ownerLog(Company $acme): array
{
    /** @var list<array{event: string, actor_id: string|null, properties: mixed}> */
    return inCompany($acme, fn () => CompanyActivity::query()->orderBy('created_at')->orderBy('id')->get(['event', 'actor_id', 'properties'])->map(fn ($r) => ['event' => $r->event, 'actor_id' => $r->actor_id, 'properties' => $r->properties])->all());
}

test('a partner with edit changes fields, recorded in the owner\'s log with the person and the partner company (P13)', function () {
    $s = partnerWithGrant('edit');

    patchJson("/api/v1/projects/{$s['project']->id}", ['title' => 'La frontera', 'budgetTier' => '1_3m'], $s['headers'])
        ->assertOk()->assertJsonPath('data.title', 'La frontera')->assertJsonPath('data.notes', null)->assertJsonPath('data.audience', 'partner_edit');

    $row = inCompany($s['acme'], fn () => Project::query()->findOrFail($s['project']->id));
    expect([$row->title, $row->budget_tier, $row->notes])->toBe(['La frontera', '1_3m', 'Secret note'])
        ->and(ownerLog($s['acme']))->toEqual([['event' => 'project.updated', 'actor_id' => $s['bea']->id, 'properties' => ['fields' => ['title', 'budget_tier'], 'as_company_id' => $s['beta']->id]]]);
});

test('C10: a partner\'s update with notes or origin is 422 and writes nothing, even with an allowed field', function (array $body, string $field) {
    $s = partnerWithGrant('edit');

    patchJson("/api/v1/projects/{$s['project']->id}", $body, $s['headers'])->assertStatus(422)->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonValidationErrors($field, 'error.fields');

    $row = inCompany($s['acme'], fn () => Project::query()->findOrFail($s['project']->id));
    expect([$row->title, $row->notes, $row->origin])->toBe(['The Border', 'Secret note', 'external'])
        ->and(ownerLog($s['acme']))->toBe([]);
})->with([
    'notes' => [['notes' => 'Mine now'], 'notes'],
    'origin' => [['origin' => 'internal'], 'origin'],
    'mixed' => [['title' => 'Allowed', 'notes' => 'Not allowed'], 'notes'],
]);

test('a partner with edit ticks the checklist, adds and removes links, comments and deletes its own, and moves the stage (P11)', function () {
    $s = partnerWithGrant('edit');
    $id = $s['project']->id;
    $h = $s['headers'];
    $theirs = inCompany($s['acme'], fn () => ProjectComment::query()->create(['project_id' => $id, 'author_id' => $s['ana']->id, 'body' => 'Owner says']));

    putJson("/api/v1/projects/$id/checklist/dev_deck", ['done' => true], $h)->assertOk();
    $linkId = jsonString(postJson("/api/v1/projects/$id/links", ['url' => 'example.test/bible'], $h)->assertOk(), 'data.links.0.id');
    deleteJson("/api/v1/projects/$id/links/$linkId", [], $h)->assertOk();
    $mine = jsonString(postJson("/api/v1/projects/$id/comments", ['body' => 'Partner says'], $h)->assertCreated(), 'data.id');
    deleteJson("/api/v1/projects/$id/comments/{$theirs->id}", [], $h)->assertForbidden();
    deleteJson("/api/v1/projects/$id/comments/$mine", [], $h)->assertNoContent();
    postJson("/api/v1/projects/$id/stage", ['from' => 'packaging', 'to' => 'financing'], $h)->assertOk()->assertJsonPath('data.stage', 'financing')->assertJsonPath('data.notes', null);

    $events = array_map(fn (array $r) => $r['event'], ownerLog($s['acme']));
    expect(inCompany($s['acme'], fn () => ProjectChecklistItem::query()->where('project_id', $id)->where('done', true)->count()))->toBe(1)
        ->and(inCompany($s['acme'], fn () => ProjectLink::query()->withTrashed()->where('project_id', $id)->count()))->toBe(1)
        ->and(inCompany($s['acme'], fn () => ProjectComment::query()->withTrashed()->where('project_id', $id)->where('author_id', $s['bea']->id)->count()))->toBe(1)
        ->and($events)->toBe(['project.checklist_changed', 'project.link_added', 'project.link_removed', 'project.comment_deleted', 'project.stage_changed'])
        ->and(collect(ownerLog($s['acme']))->every(fn (array $r) => data_get($r, 'properties.as_company_id') === $s['beta']->id))->toBeTrue();
});

test('a read-only partner cannot write: every write route is 403 and nothing changes', function () {
    $s = partnerWithGrant('read');
    $id = $s['project']->id;
    $h = $s['headers'];
    $link = inCompany($s['acme'], fn () => ProjectLink::query()->create(['project_id' => $id, 'url' => 'https://example.test', 'position' => 1]));

    patchJson("/api/v1/projects/$id", ['title' => 'X'], $h)->assertForbidden();
    postJson("/api/v1/projects/$id/stage", ['from' => 'packaging', 'to' => 'financing'], $h)->assertForbidden();
    putJson("/api/v1/projects/$id/checklist/dev_deck", ['done' => true], $h)->assertForbidden();
    postJson("/api/v1/projects/$id/comments", ['body' => 'hi'], $h)->assertForbidden();
    postJson("/api/v1/projects/$id/links", ['url' => 'https://example.test'], $h)->assertForbidden();
    deleteJson("/api/v1/projects/$id/links/{$link->id}", [], $h)->assertForbidden();

    expect(inCompany($s['acme'], fn () => Project::query()->findOrFail($id)->only(['title', 'stage'])))->toBe(['title' => 'The Border', 'stage' => 'packaging'])
        ->and(ownerLog($s['acme']))->toBe([]);
});

test('C1: a partner owner with edit cannot archive, restore, manage people or partners, or reach another project of the owner', function () {
    $s = partnerWithGrant('edit');
    $id = $s['project']->id;
    $h = $s['headers'];
    $other = makeProject($s['acme'], ['title' => 'Acme only']);
    $member = memberOf($s['acme']);

    postJson("/api/v1/projects/$id/archive", [], $h)->assertForbidden();
    postJson("/api/v1/projects/$id/restore", [], $h)->assertForbidden();
    postJson("/api/v1/projects/$id/people", ['membershipId' => membershipOf($s['acme'], $member)->id], $h)->assertForbidden();
    deleteJson("/api/v1/projects/$id/people/{$s['ana']->id}", [], $h)->assertForbidden();
    getJson("/api/v1/projects/$id/partners", $h)->assertForbidden();
    postJson("/api/v1/projects/$id/partners", ['code' => 'ZZZZ-ZZZZ-ZZZZ', 'access' => 'edit'], $h)->assertForbidden();
    patchJson("/api/v1/projects/{$other->id}", ['title' => 'X'], $h)->assertNotFound();
    getJson("/api/v1/projects/{$other->id}", $h)->assertNotFound();

    expect(inCompany($s['acme'], fn () => Project::query()->findOrFail($id)->deleted_at))->toBeNull()
        ->and(ownerLog($s['acme']))->toBe([]);
});

test('C5: every partner write on an archived shared project is 409 project_archived', function () {
    $s = partnerWithGrant('edit');
    $id = $s['project']->id;
    inCompany($s['acme'], fn () => Project::query()->find($id)?->delete());

    patchJson("/api/v1/projects/$id", ['title' => 'X'], $s['headers'])->assertStatus(409)->assertJsonPath('error.code', 'project_archived');
    putJson("/api/v1/projects/$id/checklist/dev_deck", ['done' => true], $s['headers'])->assertStatus(409);
    postJson("/api/v1/projects/$id/links", ['url' => 'https://example.test'], $s['headers'])->assertStatus(409);
});

test('a third company cannot write to a shared project (404)', function () {
    $s = partnerWithGrant('edit');
    $third = makeCompany();

    patchJson("/api/v1/projects/{$s['project']->id}", ['title' => 'X'], actingInCompany(memberOf($third, 'owner'), $third))->assertNotFound();
});
