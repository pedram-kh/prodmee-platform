<?php

use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Slate\Models\Project;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
| Showcases, owner side (P2-04, QA4, DA-T14, C1, C2, DA-T13): who sees and changes them, eligible in
| every way but one; documents off by default; soft delete; one row removed per removed project.
*/

/** @return array{acme: Company, owner: User, member: User, external: User, mine: Project, mine2: Project, other: Project} */
function showcaseSetup(): array
{
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner');
    $member = memberOf($acme, 'member');
    $external = memberOf($acme, 'external');
    $mine = makeProject($acme, ['title' => 'Costa Norte', 'people' => [$member, $external]]);
    $mine2 = makeProject($acme, ['title' => 'Faro', 'people' => [$member]]);
    $other = makeProject($acme, ['title' => 'Not hers']);

    return compact('acme', 'owner', 'member', 'external', 'mine', 'mine2', 'other');
}

/**
 * @param  array<string, string>  $headers
 * @return list<mixed>
 */
function showcaseTitles(array $headers): array
{
    app('auth')->forgetGuards();

    return array_column((array) getJson('/api/v1/showcases', $headers)->assertOk()->json('data'), 'title');
}

test('C1: a new showcase shares no documents unless asked; the answer has exactly its keys', function () {
    $s = showcaseSetup();
    $r = postJson('/api/v1/showcases', ['title' => 'Q4 slate', 'projectIds' => [$s['mine2']->id, $s['mine']->id]], actingInCompany($s['owner'], $s['acme']))->assertCreated();

    expect(array_keys((array) $r->json('data')))->toBe(['id', 'title', 'note', 'url', 'projects', 'shareDocuments', 'expiresAt', 'viewCount', 'lastViewedAt', 'createdAt'])
        ->and($r->json('data.shareDocuments'))->toBeFalse()
        ->and($r->json('data.projects'))->toBe([['id' => $s['mine2']->id, 'title' => 'Faro'], ['id' => $s['mine']->id, 'title' => 'Costa Norte']])
        ->and(jsonString($r, 'data.url'))->toContain('/s/sc_')
        ->and(DB::table('showcases')->value('share_documents'))->toBeFalse();
});

test('DA-T14: a member sees only showcases whose projects they all see; others are not listed and 404', function () {
    $s = showcaseSetup();
    [$theirs] = makeShowcase($s['acme'], [$s['mine'], $s['mine2']], ['title' => 'Hers']);
    [$mixed] = makeShowcase($s['acme'], [$s['mine'], $s['other']], ['title' => 'Mixed']);
    $mh = actingInCompany($s['member'], $s['acme']);

    expect(showcaseTitles(actingInCompany($s['owner'], $s['acme'])))->toEqualCanonicalizing(['Hers', 'Mixed'])
        ->and(showcaseTitles($mh))->toBe(['Hers']);
    foreach ([fn () => patchJson("/api/v1/showcases/{$mixed->id}", ['title' => 'x'], $mh), fn () => postJson("/api/v1/showcases/{$mixed->id}/regenerate", [], $mh), fn () => deleteJson("/api/v1/showcases/{$mixed->id}", [], $mh)] as $call) {
        app('auth')->forgetGuards();
        $call()->assertNotFound();
    }
    app('auth')->forgetGuards();
    patchJson("/api/v1/showcases/{$theirs->id}", ['title' => 'Hers, renamed'], $mh)->assertOk();
});

test('DA-T14: adding a project the person does not see, or of another company, is 403; nothing changes', function () {
    $s = showcaseSetup();
    [$theirs] = makeShowcase($s['acme'], [$s['mine']], ['title' => 'Hers']);
    $foreign = makeProject(makeCompany());
    $mh = actingInCompany($s['member'], $s['acme']);

    postJson('/api/v1/showcases', ['title' => 'x', 'projectIds' => [$s['mine']->id, $s['other']->id]], $mh)->assertForbidden();
    app('auth')->forgetGuards();
    patchJson("/api/v1/showcases/{$theirs->id}", ['projectIds' => [$s['mine']->id, $s['other']->id]], $mh)->assertForbidden();
    app('auth')->forgetGuards();
    postJson('/api/v1/showcases', ['title' => 'x', 'projectIds' => [$foreign->id]], actingInCompany($s['owner'], $s['acme']))->assertForbidden();

    expect(DB::table('showcases')->count())->toBe(1)
        ->and(DB::table('showcase_projects')->pluck('project_id')->all())->toBe([$s['mine']->id]);
});

test('QA4, D-A6: externals and partner companies get nothing', function () {
    $s = showcaseSetup();
    makeShowcase($s['acme'], [$s['mine']]);
    getJson('/api/v1/showcases', actingInCompany($s['external'], $s['acme']))->assertForbidden();
    app('auth')->forgetGuards();
    postJson('/api/v1/showcases', ['title' => 'x', 'projectIds' => [$s['mine']->id]], actingInCompany($s['external'], $s['acme']))->assertForbidden();

    $partner = makeCompany();
    $person = memberOf($partner, 'owner');
    makePartnership($s['mine'], $partner, 'edit', 'active', [$person]);
    app('auth')->forgetGuards();
    expect(getJson('/api/v1/showcases', actingInCompany($person, $partner))->assertOk()->json('data'))->toBe([]);
    app('auth')->forgetGuards();
    postJson('/api/v1/showcases', ['title' => 'x', 'projectIds' => [$s['mine']->id]], actingInCompany($person, $partner))->assertForbidden();
});

test('an archived project cannot be added (409)', function () {
    $s = showcaseSetup();
    inCompany($s['acme'], fn () => $s['mine2']->delete());
    postJson('/api/v1/showcases', ['title' => 'x', 'projectIds' => [$s['mine2']->id]], actingInCompany($s['owner'], $s['acme']))
        ->assertConflict()->assertJsonPath('error.code', 'project_archived');
});

test('C2: changing the projects removes only the dropped row and reorders; delete is soft and the token stops', function () {
    $s = showcaseSetup();
    [$showcase, $token] = makeShowcase($s['acme'], [$s['mine'], $s['mine2'], $s['other']]);
    [$untouched] = makeShowcase($s['acme'], [$s['mine'], $s['other']], ['title' => 'Untouched']);
    $h = actingInCompany($s['owner'], $s['acme']);

    patchJson("/api/v1/showcases/{$showcase->id}", ['projectIds' => [$s['other']->id, $s['mine']->id]], $h)->assertOk()
        ->assertJsonPath('data.projects.0.id', $s['other']->id)->assertJsonPath('data.projects.1.id', $s['mine']->id);
    expect(DB::table('showcase_projects')->where('showcase_id', $untouched->id)->count())->toBe(2)
        ->and(DB::table('showcase_projects')->where('showcase_id', $showcase->id)->count())->toBe(2);

    getJson('/api/v1/public/showcase/'.$token)->assertOk();
    app('auth')->forgetGuards();
    deleteJson("/api/v1/showcases/{$showcase->id}", [], $h)->assertNoContent();
    getJson('/api/v1/public/showcase/'.$token)->assertNotFound()->assertJsonPath('error.code', 'link_unavailable');
    $row = DB::table('showcases')->where('id', $showcase->id)->first(['deleted_at', 'deleted_by']);
    expect($row?->deleted_at)->not->toBeNull()->and($row?->deleted_by)->toBe($s['owner']->id)
        ->and(DB::table('showcases')->whereNull('deleted_at')->pluck('id')->all())->toBe([$untouched->id]);
});

test('a new link stops the old one at once; activity names the change, never the token', function () {
    $s = showcaseSetup();
    $h = actingInCompany($s['owner'], $s['acme']);
    $r = postJson('/api/v1/showcases', ['title' => 'Q4', 'projectIds' => [$s['mine']->id]], $h);
    $id = jsonString($r, 'data.id');
    $old = jsonString($r, 'data.url');
    app('auth')->forgetGuards();
    $new = jsonString(postJson("/api/v1/showcases/{$id}/regenerate", [], $h)->assertOk(), 'data.url');
    app('auth')->forgetGuards();
    patchJson("/api/v1/showcases/{$id}", ['note' => 'For Netflix', 'shareDocuments' => true], $h)->assertOk();

    getJson('/api/v1/public/showcase/'.substr($old, strrpos($old, '/') + 1))->assertNotFound();
    getJson('/api/v1/public/showcase/'.substr($new, strrpos($new, '/') + 1))->assertOk();
    $rows = CompanyActivity::query()->withoutGlobalScopes()->where('subject_id', $id)->orderBy('id')->get();
    expect($rows->pluck('event')->all())->toBe(['showcase.created', 'showcase.regenerated', 'showcase.updated'])
        ->and($rows->last()?->properties)->toBe(['fields' => ['note', 'share_documents']])
        ->and(json_encode($rows->toArray()))->not->toContain(substr($old, strrpos($old, '/') + 4))
        ->and(json_encode($rows->toArray()))->not->toContain(substr($new, strrpos($new, '/') + 4));
    app('auth')->forgetGuards();
    $activity = getJson('/api/v1/company/activity', $h)->assertOk()->json('data');
    expect(array_column((array) $activity, 'subject'))->toContain(['type' => 'showcase', 'id' => $id, 'label' => 'Q4']);
});
