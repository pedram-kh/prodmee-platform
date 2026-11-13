<?php

use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;

/*
| Reading company activity (P1-05, D4, P13 = A) and your sign-in history.
*/

beforeEach(fn () => Mail::fake());

test('owners and admins read company activity; a member and an external get 403', function (string $role, int $status) {
    $company = makeCompany();
    memberOf($company, 'owner');
    $viewer = memberOf($company, $role);

    getJson('/api/v1/company/activity', actingInCompany($viewer, $company))->assertStatus($status);
})->with([
    'owner' => ['owner', 200],
    'admin' => ['admin', 200],
    'member' => ['member', 403],
    'external' => ['external', 403],
]);

test('another company\'s activity is invisible (same user, owner in both)', function () {
    $acme = makeCompany();
    $beta = makeCompany();
    $owner = memberOf($acme, 'owner');
    addMember($beta, $owner, 'owner');
    $member = memberOf($acme, 'member');
    patchJson('/api/v1/company/members/'.membershipOf($acme, $member)->id, ['role' => 'admin'], actingInCompany($owner, $acme))->assertOk();

    getJson('/api/v1/company/activity', actingInCompany($owner, $acme))->assertOk()->assertJsonCount(1, 'data');
    getJson('/api/v1/company/activity', actingInCompany($owner, $beta))->assertOk()->assertJsonCount(0, 'data');
});

test('activity filters by event and actor and pages by cursor, newest first', function () {
    $company = makeCompany(['name' => 'Acme']);
    $owner = memberOf($company, 'owner', ['name' => 'Olga Owner']);
    $admin = memberOf($company, 'admin', ['name' => 'Ada Admin']);
    $member = memberOf($company, 'member', ['name' => 'Mia Member']);
    $id = membershipOf($company, $member)->id;
    patchJson("/api/v1/company/members/{$id}", ['role' => 'admin'], actingInCompany($owner, $company))->assertOk();
    travel(1)->seconds();
    postJson("/api/v1/company/members/{$id}/disable", [], actingInCompany($admin, $company))->assertOk();
    travel(1)->seconds();
    postJson('/api/v1/company/invitations', ['email' => 'lucia@example.test', 'name' => 'Lucía', 'role' => 'member'], actingInCompany($owner, $company))->assertCreated();

    $all = getJson('/api/v1/company/activity', actingInCompany($owner, $company))->assertOk();
    expect($all->json('data.*.event'))->toBe(['invitation.created', 'member.disabled', 'member.role_changed'])
        ->and($all->json('data.2'))->toMatchArray([
            'actor' => ['id' => $owner->id, 'name' => 'Olga Owner'],
            'subject' => ['type' => 'membership', 'id' => $id, 'label' => 'Mia Member'],
        ])
        ->and($all->json('data.0.subject.label'))->toBe('lucia@example.test');

    getJson('/api/v1/company/activity?event=member.disabled', actingInCompany($owner, $company))->assertJsonPath('data.*.event', ['member.disabled']);
    getJson("/api/v1/company/activity?actor={$admin->id}", actingInCompany($owner, $company))->assertJsonPath('data.*.event', ['member.disabled']);
    getJson('/api/v1/company/activity?event=auth.signed_in', actingInCompany($owner, $company))->assertStatus(422);

    $first = getJson('/api/v1/company/activity?limit=2', actingInCompany($owner, $company))->assertJsonCount(2, 'data');
    $cursor = $first->json('meta.nextCursor');
    assert(is_string($cursor));
    getJson('/api/v1/company/activity?limit=2&cursor='.urlencode($cursor), actingInCompany($owner, $company))->assertJsonPath('data.*.event', ['member.role_changed']);
});

test('names are resolved at read time; no row holds a name or an email', function () {
    $company = makeCompany(['name' => 'Acme']);
    $owner = memberOf($company, 'owner', ['name' => 'Olga Owner', 'email' => 'olga@example.test']);
    $member = memberOf($company, 'member', ['name' => 'Mia Member']);
    patchJson('/api/v1/company/members/'.membershipOf($company, $member)->id, ['role' => 'admin'], actingInCompany($owner, $company))->assertOk();
    postJson('/api/v1/company/invitations', ['email' => 'lucia@example.test', 'name' => 'Lucía Pérez', 'role' => 'member'], actingInCompany($owner, $company))->assertCreated();

    $stored = json_encode(DB::table('company_activity')->get()->all());
    foreach (['Olga', 'Mia', 'Lucía', 'Acme', '@example.test'] as $needle) {
        expect($stored)->not->toContain($needle);
    }

    // Renaming a person changes what the page shows, without touching a row.
    User::query()->whereKey($owner->id)->update(['name' => 'Olga Renamed']);
    getJson('/api/v1/company/activity', actingInCompany($owner, $company))->assertJsonPath('data.1.actor.name', 'Olga Renamed');
});

test('sign-in history shows only my own auth events', function () {
    $me = User::factory()->create();
    $other = User::factory()->create();
    postJson('/api/v1/auth/logout', [], signedInHeaders($me))->assertNoContent();
    postJson('/api/v1/auth/logout', [], signedInHeaders($other))->assertNoContent();
    // A profile change is account activity but not sign-in history.
    Pest\Laravel\putJson('/api/v1/me/profile', ['displayName' => 'Me', 'headline' => null, 'bio' => null, 'availability' => null, 'visibility' => 'public',
        'languages' => [], 'skills' => [], 'links' => [], 'roles' => [], 'locations' => [], 'credits' => []], signedInHeaders($me))->assertOk();

    getJson('/api/v1/me/sign-ins', signedInHeaders($me))->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.event', 'auth.signed_out')
        ->assertJsonPath('data.0.reason', null);
    app('auth')->forgetGuards(); // the guard keeps the last user within a test (P1-02 trap)
    getJson('/api/v1/me/sign-ins')->assertUnauthorized();
});
