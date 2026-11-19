<?php

use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Slate\Models\TalentCandidate;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
| The talent shortlist (P2-05 B-S3; QB1 = B, QB12 = B, DB-12, DB-13, DB-14, S7): the company and its
| partners read it, never an external; internal people and a partner with edit write it, the partner
| through setter S7 and removing only its own; the status is picked from five.
*/

function shortlistUrl(string $projectId, string $rest = ''): string
{
    return "/api/v1/projects/{$projectId}/shortlist{$rest}";
}

test('QB1 = B: the company and both partners read the shortlist; an external and a member off the project get 404', function () {
    $w = depthWorld();
    postJson(shortlistUrl($w['project']->id), ['category' => 'cast', 'name' => 'Ana Torres'], ($w['as'])('owner'))->assertCreated();

    foreach (['owner', 'member', 'reader', 'editor'] as $who) {
        expect(getJson(shortlistUrl($w['project']->id), ($w['as'])($who))->assertOk()->json('data.*.name'))->toBe(['Ana Torres']);
    }
    getJson(shortlistUrl($w['project']->id), ($w['as'])('external'))->assertNotFound();
    getJson(shortlistUrl($w['project']->id), ($w['as'])('outsider'))->assertNotFound();
});

test('a member and a partner with edit add names (the partner through S7, as the owner\'s row); a read partner 403, an external 404', function () {
    $w = depthWorld();
    $r = postJson(shortlistUrl($w['project']->id), ['category' => 'director', 'name' => 'Lucía Puenzo', 'role' => 'Director', 'note' => 'Loved the bible'], ($w['as'])('member'))->assertCreated();
    expect($r->json('data'))->toMatchArray(['category' => 'director', 'name' => 'Lucía Puenzo', 'role' => 'Director', 'status' => 'potential', 'note' => 'Loved the bible', 'source' => 'person', 'can' => ['edit' => true, 'remove' => true]]);

    $p = postJson(shortlistUrl($w['project']->id), ['category' => 'cast', 'name' => 'Partner pick'], ($w['as'])('editor'))->assertCreated();
    postJson(shortlistUrl($w['project']->id), ['category' => 'cast', 'name' => 'X'], ($w['as'])('reader'))->assertForbidden();
    postJson(shortlistUrl($w['project']->id), ['category' => 'cast', 'name' => 'X'], ($w['as'])('external'))->assertNotFound();

    $row = DB::table('talent_candidates')->where('id', jsonString($p, 'data.id'))->first();
    expect($row?->company_id)->toBe($w['acme']->id)
        ->and($row?->added_as_company_id)->toBe($w['editCo']->id)
        ->and($row?->created_by)->toBe($w['editor']->id);
});

test('QB12 = B: the status is picked from five; anything else is 422; the order is director, cast, producer', function () {
    $w = depthWorld();
    $h = ($w['as'])('owner');
    $prod = jsonString(postJson(shortlistUrl($w['project']->id), ['category' => 'producer', 'name' => 'P'], $h), 'data.id');
    $cast = jsonString(postJson(shortlistUrl($w['project']->id), ['category' => 'cast', 'name' => 'C'], $h), 'data.id');
    postJson(shortlistUrl($w['project']->id), ['category' => 'director', 'name' => 'D'], $h)->assertCreated();

    patchJson(shortlistUrl($w['project']->id, "/{$cast}"), ['status' => 'attached'], $h)->assertOk()->assertJsonPath('data.status', 'attached');
    patchJson(shortlistUrl($w['project']->id, "/{$cast}"), ['status' => 'cycled'], $h)->assertStatus(422);
    postJson(shortlistUrl($w['project']->id), ['category' => 'writer', 'name' => 'W'], $h)->assertStatus(422);
    expect(getJson(shortlistUrl($w['project']->id), $h)->json('data.*.name'))->toBe(['D', 'C', 'P'])
        ->and($prod)->toBeString();
});

test('a partner with edit changes any name but removes only what its own people added', function () {
    $w = depthWorld();
    $mine = jsonString(postJson(shortlistUrl($w['project']->id), ['category' => 'cast', 'name' => 'Owner pick'], ($w['as'])('owner')), 'data.id');
    $theirs = jsonString(postJson(shortlistUrl($w['project']->id), ['category' => 'cast', 'name' => 'Partner pick'], ($w['as'])('editor')), 'data.id');
    $e = ($w['as'])('editor');

    patchJson(shortlistUrl($w['project']->id, "/{$mine}"), ['status' => 'contacted'], $e)->assertOk();
    $list = getJson(shortlistUrl($w['project']->id), $e)->json('data');
    expect(array_column((array) $list, 'can'))->toBe([['edit' => true, 'remove' => false], ['edit' => true, 'remove' => true]]);
    deleteJson(shortlistUrl($w['project']->id, "/{$mine}"), [], $e)->assertForbidden();
    deleteJson(shortlistUrl($w['project']->id, "/{$theirs}"), [], $e)->assertNoContent();
    deleteJson(shortlistUrl($w['project']->id, "/{$mine}"), [], ($w['as'])('reader'))->assertForbidden();
    deleteJson(shortlistUrl($w['project']->id, "/{$mine}"), [], ($w['as'])('member'))->assertNoContent();

    expect(inCompany($w['acme'], fn () => TalentCandidate::query()->withTrashed()->whereNotNull('deleted_at')->count()))->toBe(2);
});

test('a name of another project is 404; removal is soft and removes only its target', function () {
    $w = depthWorld();
    $h = ($w['as'])('owner');
    $other = makeProject($w['acme']);
    $a = jsonString(postJson(shortlistUrl($w['project']->id), ['category' => 'cast', 'name' => 'A'], $h), 'data.id');
    postJson(shortlistUrl($w['project']->id), ['category' => 'cast', 'name' => 'B'], $h)->assertCreated();

    patchJson(shortlistUrl($other->id, "/{$a}"), ['name' => 'X'], $h)->assertNotFound();
    deleteJson(shortlistUrl($other->id, "/{$a}"), [], $h)->assertNotFound();
    deleteJson(shortlistUrl($w['project']->id, "/{$a}"), [], $h)->assertNoContent();
    expect(DB::table('talent_candidates')->whereNull('deleted_at')->pluck('name')->all())->toBe(['B'])
        ->and(DB::table('talent_candidates')->count())->toBe(2);
});

test('DB-12: activity names the category and the kind of change, never a name; a partner\'s write is in both logs', function () {
    $w = depthWorld();
    $id = jsonString(postJson(shortlistUrl($w['project']->id), ['category' => 'cast', 'name' => 'Secret Star', 'note' => 'Secret fee'], ($w['as'])('owner')), 'data.id');
    patchJson(shortlistUrl($w['project']->id, "/{$id}"), ['status' => 'interested'], ($w['as'])('owner'))->assertOk();
    patchJson(shortlistUrl($w['project']->id, "/{$id}"), ['note' => 'Changed'], ($w['as'])('owner'))->assertOk();
    postJson(shortlistUrl($w['project']->id), ['category' => 'producer', 'name' => 'Partner pick'], ($w['as'])('editor'))->assertCreated();

    $owner = inCompany($w['acme'], fn () => CompanyActivity::query()->where('event', 'project.shortlist_changed')->orderBy('created_at')->orderBy('id')->get());
    expect($owner->pluck('properties')->all())->toEqual([
        ['category' => 'cast', 'change' => 'added'], ['category' => 'cast', 'change' => 'status'],
        ['category' => 'cast', 'change' => 'updated'], ['category' => 'producer', 'change' => 'added', 'as_company_id' => $w['editCo']->id],
    ])->and(json_encode($owner->all()))->not->toContain('Secret');
    $partner = inCompany($w['editCo'], fn () => CompanyActivity::query()->where('event', 'project.shortlist_changed')->get());
    expect($partner)->toHaveCount(1)->and($partner->first()?->subject_type)->toBe('partnership');
});

test('DB-13: every shortlist write on an archived project is 409; reading still works', function () {
    $w = depthWorld();
    $h = ($w['as'])('owner');
    $id = jsonString(postJson(shortlistUrl($w['project']->id), ['category' => 'cast', 'name' => 'A'], $h), 'data.id');
    inCompany($w['acme'], fn () => $w['project']->delete());

    postJson(shortlistUrl($w['project']->id), ['category' => 'cast', 'name' => 'B'], $h)->assertStatus(409)->assertJsonPath('error.code', 'project_archived');
    patchJson(shortlistUrl($w['project']->id, "/{$id}"), ['status' => 'passed'], $h)->assertStatus(409);
    deleteJson(shortlistUrl($w['project']->id, "/{$id}"), [], $h)->assertStatus(409);
    getJson(shortlistUrl($w['project']->id), $h)->assertOk()->assertJsonPath('data.0.can', ['edit' => false, 'remove' => false]);
});
