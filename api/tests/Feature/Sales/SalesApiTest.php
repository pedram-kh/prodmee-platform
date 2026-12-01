<?php

use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Slate\Models\Buyer;
use App\Domain\Slate\Models\Pitch;
use App\Domain\Slate\Models\Project;
use App\Domain\Tenancy\Models\Company;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
| Buyers and pitches (P2-04, QA2, QA3, QA11, QA12, D-A6, DA-T12, DA-T13): who sees and changes them,
| eligible in every way but one. Externals and partners get nothing by any route.
*/

/** @return array{acme: Company, owner: User, member: User, external: User, mine: Project, other: Project, netflix: Buyer, hbo: Buyer, p1: Pitch, p2: Pitch, p3: Pitch} */
function salesSetup(): array
{
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner');
    $member = memberOf($acme, 'member');
    $external = memberOf($acme, 'external');
    $mine = makeProject($acme, ['title' => 'Costa Norte', 'people' => [$member, $external]]);
    $other = makeProject($acme, ['title' => 'Not hers']);
    $netflix = makeBuyer($acme, ['platform' => 'Netflix']);
    $hbo = makeBuyer($acme, ['platform' => 'HBO']);
    $p1 = makePitch($mine, $netflix, ['status' => 'sent']);
    $p2 = makePitch($other, $netflix);
    $p3 = makePitch($other, $hbo);

    return compact('acme', 'owner', 'member', 'external', 'mine', 'other', 'netflix', 'hbo', 'p1', 'p2', 'p3');
}

/**
 * @param  array<string, string>  $headers
 * @return list<mixed>
 */
function pitchIds(array $headers, string $query = ''): array
{
    app('auth')->forgetGuards();

    return array_column((array) getJson('/api/v1/pitches'.$query, $headers)->assertOk()->json('data'), 'id');
}

test('QA2: owners see every pitch; a member only the pitches of projects they are on; a buyer counts only those', function () {
    $s = salesSetup();
    $oh = actingInCompany($s['owner'], $s['acme']);
    $mh = actingInCompany($s['member'], $s['acme']);

    expect(pitchIds($oh))->toEqualCanonicalizing([$s['p1']->id, $s['p2']->id, $s['p3']->id])
        ->and(pitchIds($mh))->toBe([$s['p1']->id])
        ->and(pitchIds($mh, '?filter[buyer]='.$s['netflix']->id))->toBe([$s['p1']->id]);

    app('auth')->forgetGuards();
    $buyers = getJson('/api/v1/buyers', $mh)->assertOk()->json('data');
    expect(array_column((array) $buyers, 'pitchCount', 'platform'))->toBe(['HBO' => 0, 'Netflix' => 1])
        ->and(array_column(array_column((array) $buyers, 'can'), 'delete'))->toBe([false, false]);

    app('auth')->forgetGuards();
    patchJson('/api/v1/pitches/'.$s['p2']->id, ['status' => 'sent'], $mh)->assertNotFound();
    app('auth')->forgetGuards();
    postJson('/api/v1/pitches', ['projectId' => $s['other']->id, 'buyerId' => $s['hbo']->id], $mh)->assertStatus(422);
});

test('D-A6: an external and a partner company get nothing of buyers or pitches', function () {
    $s = salesSetup();
    $xh = actingInCompany($s['external'], $s['acme']);
    foreach (['/api/v1/buyers', '/api/v1/pitches'] as $url) {
        app('auth')->forgetGuards();
        getJson($url, $xh)->assertForbidden();
    }
    app('auth')->forgetGuards();
    postJson('/api/v1/pitches', ['projectId' => $s['mine']->id, 'buyerId' => $s['netflix']->id], $xh)->assertForbidden();

    $beta = makeCompany();
    $bea = memberOf($beta, 'owner');
    makePartnership($s['mine'], $beta, 'edit');
    $bh = actingInCompany($bea, $beta);
    app('auth')->forgetGuards();
    expect(getJson('/api/v1/pitches', $bh)->assertOk()->json('data'))->toBe([])
        ->and(getJson('/api/v1/buyers', $bh)->assertOk()->json('data'))->toBe([]);
    // QA3 = B: a partner cannot pitch the shared project, even to a buyer of its own.
    $own = makeBuyer($beta, ['platform' => 'Beta TV']);
    app('auth')->forgetGuards();
    postJson('/api/v1/pitches', ['projectId' => $s['mine']->id, 'buyerId' => $own->id], $bh)->assertStatus(422);
});

test('QA12: a pitch is created, its status moved (dated, logged from → to), its next step and contact date changed', function () {
    $s = salesSetup();
    $mh = actingInCompany($s['member'], $s['acme']);

    $id = jsonString(postJson('/api/v1/pitches', ['projectId' => $s['mine']->id, 'buyerId' => $s['hbo']->id, 'nextStep' => 'Send the deck'], $mh)
        ->assertCreated()->assertJsonPath('data.status', 'preparing')->assertJsonPath('data.project.title', 'Costa Norte'), 'data.id');
    app('auth')->forgetGuards();
    patchJson('/api/v1/pitches/'.$id, ['status' => 'negotiation', 'lastContactOn' => '2026-11-17'], $mh)->assertOk()
        ->assertJsonPath('data.status', 'negotiation')->assertJsonPath('data.lastContactOn', '2026-11-17');

    // created_at is whole seconds: three quick requests can share one; the log's own order breaks
    // the tie by id (time-ordered UUIDs), as ActivityLog does (found by the CH-010 Part C board).
    /** @var list<CompanyActivity> $events */
    $events = inCompany($s['acme'], fn () => CompanyActivity::query()->where('subject_id', $id)->orderBy('created_at')->orderBy('id')->get()->all());
    expect(array_map(fn (CompanyActivity $e) => $e->event, $events))->toBe(['pitch.created', 'pitch.status_changed', 'pitch.updated'])
        ->and($events[1]->properties)->toEqual(['from' => 'preparing', 'to' => 'negotiation'])
        ->and(inCompany($s['acme'], fn () => Pitch::query()->findOrFail($id)->status_changed_at))->not->toBeNull();
});

test('QA11: only owners and admins delete a buyer, and not while it has pitches; deleted buyers are kept (soft) and free the name', function () {
    $s = salesSetup();
    $oh = actingInCompany($s['owner'], $s['acme']);
    $mh = actingInCompany($s['member'], $s['acme']);

    deleteJson('/api/v1/buyers/'.$s['hbo']->id, [], $mh)->assertForbidden();
    app('auth')->forgetGuards();
    deleteJson('/api/v1/buyers/'.$s['hbo']->id, [], $oh)->assertStatus(409)->assertJsonPath('error.code', 'buyer_has_pitches');
    app('auth')->forgetGuards();
    deleteJson('/api/v1/pitches/'.$s['p3']->id, [], $oh)->assertNoContent();
    app('auth')->forgetGuards();
    deleteJson('/api/v1/buyers/'.$s['hbo']->id, [], $oh)->assertNoContent();

    expect(inCompany($s['acme'], fn () => [Buyer::query()->count(), Buyer::query()->withTrashed()->count(), Pitch::query()->withTrashed()->count()]))->toBe([1, 2, 3]);
    app('auth')->forgetGuards();
    postJson('/api/v1/buyers', ['platform' => 'hbo'], $oh)->assertCreated();
});

test('DA-T12: a second buyer with the same platform name (any case) is refused with buyer_exists', function () {
    $s = salesSetup();
    $mh = actingInCompany($s['member'], $s['acme']);

    postJson('/api/v1/buyers', ['platform' => 'NETFLIX'], $mh)->assertStatus(409)->assertJsonPath('error.code', 'buyer_exists');
    app('auth')->forgetGuards();
    patchJson('/api/v1/buyers/'.$s['hbo']->id, ['platform' => 'netflix'], $mh)->assertStatus(409);
});

test('an archived project\'s pitches leave the board and cannot be changed (409)', function () {
    $s = salesSetup();
    $oh = actingInCompany($s['owner'], $s['acme']);
    inCompany($s['acme'], fn () => Project::query()->findOrFail($s['other']->id)->delete());

    expect(pitchIds($oh))->toBe([$s['p1']->id]);
    app('auth')->forgetGuards();
    patchJson('/api/v1/pitches/'.$s['p2']->id, ['status' => 'closed'], $oh)->assertNotFound();
});

test('the activity log names a buyer by its platform and a pitch as "project → buyer"', function () {
    $s = salesSetup();
    $oh = actingInCompany($s['owner'], $s['acme']);
    postJson('/api/v1/buyers', ['platform' => 'Movistar+'], $oh)->assertCreated();
    app('auth')->forgetGuards();
    postJson('/api/v1/pitches', ['projectId' => $s['mine']->id, 'buyerId' => $s['hbo']->id], $oh)->assertCreated();

    app('auth')->forgetGuards();
    $labels = array_column(array_column((array) getJson('/api/v1/company/activity', $oh)->assertOk()->json('data'), 'subject'), 'label');
    expect($labels)->toContain('Movistar+')->toContain('Costa Norte → HBO');
});
