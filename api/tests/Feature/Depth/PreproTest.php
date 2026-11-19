<?php

use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Slate\Models\PreproItem;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
| Pre-production (P2-05 B-S4; QB3 = B, C4, DB-2, DB-9, DB-12, DB-13): the four lists and the four
| document folders. An external sees the lists without costs and never the contracts folder; a
| partner with edit edits items but never sets or changes a cost (403), and removes only its own.
*/

function preproUrl(string $projectId, string $rest = ''): string
{
    return "/api/v1/projects/{$projectId}/prepro{$rest}";
}

test('QB3 = B: everyone on the project reads the lists; an external sees no costs and no currency; a member off it 404', function () {
    $w = depthWorld();
    postJson(preproUrl($w['project']->id), ['list' => 'cast', 'name' => 'Ana Torres', 'detail' => 'Lead', 'costMinor' => 500000], ($w['as'])('owner'))->assertOk();

    foreach (['owner', 'member', 'reader', 'editor'] as $who) {
        expect(getJson(preproUrl($w['project']->id), ($w['as'])($who))->assertOk()->json('data.items.0.costMinor'))->toBe(500000);
    }
    $ext = getJson(preproUrl($w['project']->id), ($w['as'])('external'))->assertOk();
    expect($ext->json('data'))->toMatchArray(['currency' => null, 'seesCosts' => false, 'can' => ['edit' => false, 'setCost' => false]])
        ->and($ext->json('data.items.0'))->toBe(['id' => $ext->json('data.items.0.id'), 'list' => 'cast', 'name' => 'Ana Torres', 'detail' => 'Lead', 'costMinor' => null, 'can' => ['remove' => false]])
        ->and((string) $ext->getContent())->not->toContain('500000');
    getJson(preproUrl($w['project']->id), ($w['as'])('outsider'))->assertNotFound();
});

test('C4: a partner with edit adds and renames items but never sets or changes a cost (403); the owner does', function () {
    $w = depthWorld();
    $r = postJson(preproUrl($w['project']->id), ['list' => 'crew', 'name' => 'Gaffer'], ($w['as'])('editor'))->assertOk();
    $id = jsonString($r, 'data.items.0.id');
    expect($r->json('data.can'))->toBe(['edit' => true, 'setCost' => false]);

    postJson(preproUrl($w['project']->id), ['list' => 'crew', 'name' => 'Grip', 'costMinor' => 100], ($w['as'])('editor'))->assertForbidden();
    postJson(preproUrl($w['project']->id), ['list' => 'crew', 'name' => 'Grip', 'costMinor' => null], ($w['as'])('editor'))->assertForbidden();
    patchJson(preproUrl($w['project']->id, "/{$id}"), ['costMinor' => 100], ($w['as'])('editor'))->assertForbidden();
    patchJson(preproUrl($w['project']->id, "/{$id}"), ['name' => 'Best boy'], ($w['as'])('editor'))->assertOk()->assertJsonPath('data.items.0.name', 'Best boy');
    expect(DB::table('prepro_items')->where('id', $id)->value('cost_minor'))->toBeNull()
        ->and(DB::table('prepro_items')->count())->toBe(1);

    patchJson(preproUrl($w['project']->id, "/{$id}"), ['costMinor' => 250000], ($w['as'])('member'))->assertOk()->assertJsonPath('data.items.0.costMinor', 250000);
    // The partner sees the cost it cannot change.
    expect(getJson(preproUrl($w['project']->id), ($w['as'])('editor'))->json('data.items.0.costMinor'))->toBe(250000);
    $row = DB::table('prepro_items')->where('id', $id)->first();
    expect($row?->company_id)->toBe($w['acme']->id)->and($row?->added_as_company_id)->toBe($w['editCo']->id);
});

test('a read partner and an external never write (403); a partner removes only its own items', function () {
    $w = depthWorld();
    $owners = jsonString(postJson(preproUrl($w['project']->id), ['list' => 'locations', 'name' => 'Beach'], ($w['as'])('owner')), 'data.items.0.id');
    postJson(preproUrl($w['project']->id), ['list' => 'locations', 'name' => 'X'], ($w['as'])('reader'))->assertForbidden();
    postJson(preproUrl($w['project']->id), ['list' => 'locations', 'name' => 'X'], ($w['as'])('external'))->assertForbidden();
    $theirs = jsonString(postJson(preproUrl($w['project']->id), ['list' => 'equipment', 'name' => 'Dolly'], ($w['as'])('editor')), 'data.items.1.id');

    deleteJson(preproUrl($w['project']->id, "/{$owners}"), [], ($w['as'])('editor'))->assertForbidden();
    deleteJson(preproUrl($w['project']->id, "/{$theirs}"), [], ($w['as'])('editor'))->assertOk()->assertJsonCount(1, 'data.items');
    deleteJson(preproUrl($w['project']->id, "/{$owners}"), [], ($w['as'])('member'))->assertOk()->assertJsonCount(0, 'data.items');
    expect(inCompany($w['acme'], fn () => PreproItem::query()->withTrashed()->count()))->toBe(2);
});

test('lists in order (cast, crew, locations, equipment); an unknown list 422; a negative cost 422; another project\'s item 404', function () {
    $w = depthWorld();
    foreach (['equipment', 'cast', 'locations', 'crew'] as $list) {
        postJson(preproUrl($w['project']->id), ['list' => $list, 'name' => $list], ($w['as'])('owner'))->assertOk();
    }
    expect(getJson(preproUrl($w['project']->id), ($w['as'])('owner'))->json('data.items.*.list'))->toBe(['cast', 'crew', 'locations', 'equipment']);
    postJson(preproUrl($w['project']->id), ['list' => 'catering', 'name' => 'x'], ($w['as'])('owner'))->assertStatus(422);
    postJson(preproUrl($w['project']->id), ['list' => 'cast', 'name' => 'x', 'costMinor' => -1], ($w['as'])('owner'))->assertStatus(422);
    $id = jsonString(getJson(preproUrl($w['project']->id), ($w['as'])('owner')), 'data.items.0.id');
    patchJson(preproUrl(makeProject($w['acme'])->id, "/{$id}"), ['name' => 'y'], ($w['as'])('owner'))->assertNotFound();
});

test('DB-12, DB-13: activity names the list and the change, never the name; archived: 409', function () {
    $w = depthWorld();
    $id = jsonString(postJson(preproUrl($w['project']->id), ['list' => 'cast', 'name' => 'Secret Star', 'costMinor' => 9], ($w['as'])('owner')), 'data.items.0.id');
    patchJson(preproUrl($w['project']->id, "/{$id}"), ['detail' => 'Secret'], ($w['as'])('owner'))->assertOk();
    $rows = inCompany($w['acme'], fn () => CompanyActivity::query()->where('event', 'project.prepro_changed')->orderBy('created_at')->orderBy('id')->get());
    expect($rows->pluck('properties')->all())->toEqual([['list' => 'cast', 'change' => 'added'], ['list' => 'cast', 'change' => 'updated']])
        ->and(json_encode($rows->all()))->not->toContain('Secret');

    inCompany($w['acme'], fn () => $w['project']->delete());
    postJson(preproUrl($w['project']->id), ['list' => 'cast', 'name' => 'B'], ($w['as'])('owner'))->assertStatus(409);
    patchJson(preproUrl($w['project']->id, "/{$id}"), ['name' => 'C'], ($w['as'])('owner'))->assertStatus(409);
    deleteJson(preproUrl($w['project']->id, "/{$id}"), [], ($w['as'])('owner'))->assertStatus(409);
});

test('QB3 = B, DB-9: the four folders in the prepro section; an external never sees contracts; DOCX in breakdown, not in schedule', function () {
    $w = depthWorld();
    $url = "/api/v1/projects/{$w['project']->id}/documents";

    expect(getJson($url.'?section=prepro', ($w['as'])('owner'))->json('meta.collections.*.key'))->toBe(['prepro_breakdown', 'prepro_schedule', 'prepro_permits', 'prepro_contracts'])
        ->and(getJson($url.'?section=prepro', ($w['as'])('external'))->json('meta.collections.*.key'))->toBe(['prepro_breakdown', 'prepro_schedule', 'prepro_permits'])
        ->and(getJson($url, ($w['as'])('owner'))->json('meta.collections.*.key'))->toBe(['pitch_deck', 'scripts', 'bible', 'budget', 'general'])
        ->and(getJson($url.'?section=nothing', ($w['as'])('owner'))->status())->toBe(422);

    uploadTo($w['project'], ($w['as'])('owner'), 'prepro_breakdown', docxBytes(), 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'Breakdown.docx')->assertStatus(202);
    uploadTo($w['project'], ($w['as'])('owner'), 'prepro_schedule', docxBytes(), 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'Schedule.docx')->assertStatus(422);
    uploadTo($w['project'], ($w['as'])('owner'), 'prepro_contracts', pdfBytes(), 'application/pdf', 'Contract.pdf')->assertStatus(202);

    $docs = getJson($url.'?section=prepro', ($w['as'])('owner'))->json('data');
    expect(array_column((array) $docs, 'collection'))->toBe(['prepro_breakdown', 'prepro_contracts'])
        ->and(getJson($url, ($w['as'])('owner'))->json('data'))->toBe([]);
    $contractId = jsonString(getJson($url.'?section=prepro', ($w['as'])('owner')), 'data.1.id');
    expect(getJson($url.'?section=prepro', ($w['as'])('external'))->json('data.*.collection'))->toBe(['prepro_breakdown']);
    getJson($url."/{$contractId}/url", ($w['as'])('external'))->assertNotFound();
    getJson($url."/{$contractId}/url", ($w['as'])('reader'))->assertOk();
});
