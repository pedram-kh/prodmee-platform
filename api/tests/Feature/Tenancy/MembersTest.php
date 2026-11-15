<?php

use App\Domain\Tenancy\Actions\OwnerGuard;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Exceptions\LastOwner;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Membership;

use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
| Members: list, change role, disable, enable (P1-02, D4, D8, P7 = A, P11 = A). Each role rule has
| "eligible in every way but one" negatives (STANDARDS §3.4). The last-owner guard is in OwnerGuard.
*/

test('the members list is visible to owner, admin and member, oldest first, with names and emails', function (string $role) {
    $company = makeCompany();
    $first = memberOf($company, 'owner', ['name' => 'Ana', 'email' => 'ana@example.test']);
    $viewer = $role === 'owner' ? $first : memberOf($company, $role);

    $response = getJson('/api/v1/company/members', actingInCompany($viewer, $company))->assertOk();

    expect($response->json('data.0'))->toBe([
        'id' => membershipOf($company, $first)->id,
        'user' => ['id' => $first->id, 'name' => 'Ana', 'email' => 'ana@example.test'],
        'role' => 'owner',
        'status' => 'active',
        'accountDisabled' => false,
        'jobTitle' => null,
        // P1-04: the member's card; with no saved profile it is built from the account name.
        'profile' => [
            'displayName' => 'Ana',
            'headline' => null,
            'primaryRole' => null,
            'locations' => [],
            'languages' => [],
            'creditCount' => 0,
            'availability' => null,
            'photo' => null,
        ],
    ]);
    expect($response->json('meta'))->toBe(['nextCursor' => null]);
})->with(['owner', 'admin', 'member']);

test('the members list is not visible to an external', function () {
    $company = makeCompany();
    memberOf($company, 'owner');
    $external = memberOf($company, 'external');

    getJson('/api/v1/company/members', actingInCompany($external, $company))->assertStatus(403)->assertJsonPath('error.code', 'forbidden');
});

test('the members list pages with a cursor', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    memberOf($company);
    memberOf($company);

    $first = getJson('/api/v1/company/members?limit=2', actingInCompany($owner, $company))->assertOk();
    expect($first->json('data'))->toHaveCount(2);
    $cursor = $first->json('meta.nextCursor');
    expect($cursor)->toBeString();
    assert(is_string($cursor));

    $second = getJson('/api/v1/company/members?limit=2&cursor='.urlencode($cursor), actingInCompany($owner, $company))->assertOk();
    expect($second->json('data'))->toHaveCount(1)->and($second->json('meta.nextCursor'))->toBeNull();
});

test('an admin can change a member to admin, member or external', function (string $to) {
    $company = makeCompany();
    memberOf($company, 'owner');
    $admin = memberOf($company, 'admin');
    $target = memberOf($company, 'member');

    patchJson('/api/v1/company/members/'.membershipOf($company, $target)->id, ['role' => $to], actingInCompany($admin, $company))
        ->assertOk()
        ->assertJsonPath('data.role', $to);

    expect(roleOf($company, $target))->toBe($to);
})->with(['admin', 'member', 'external']);

test('an admin cannot make anyone an owner', function () {
    $company = makeCompany();
    memberOf($company, 'owner');
    $admin = memberOf($company, 'admin');
    $target = memberOf($company, 'member');

    patchJson('/api/v1/company/members/'.membershipOf($company, $target)->id, ['role' => 'owner'], actingInCompany($admin, $company))
        ->assertStatus(403);

    expect(roleOf($company, $target))->toBe('member');
});

test('an admin cannot change an owner\'s role', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    memberOf($company, 'owner');
    $admin = memberOf($company, 'admin');

    patchJson('/api/v1/company/members/'.membershipOf($company, $owner)->id, ['role' => 'member'], actingInCompany($admin, $company))
        ->assertStatus(403);

    expect(roleOf($company, $owner))->toBe('owner');
});

test('an admin cannot disable an owner', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    memberOf($company, 'owner');
    $admin = memberOf($company, 'admin');

    postJson('/api/v1/company/members/'.membershipOf($company, $owner)->id.'/disable', [], actingInCompany($admin, $company))
        ->assertStatus(403);

    expect(statusOf($company, $owner))->toBe('active');
});

test('an admin can disable and enable another admin', function () {
    $company = makeCompany();
    memberOf($company, 'owner');
    $admin = memberOf($company, 'admin');
    $other = memberOf($company, 'admin');
    $id = membershipOf($company, $other)->id;

    postJson("/api/v1/company/members/{$id}/disable", [], actingInCompany($admin, $company))->assertOk()->assertJsonPath('data.status', 'disabled');
    postJson("/api/v1/company/members/{$id}/enable", [], actingInCompany($admin, $company))->assertOk()->assertJsonPath('data.status', 'active');
});

test('an owner can make a member an owner, and demote another owner while one active owner remains', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $target = memberOf($company, 'member');
    $id = membershipOf($company, $target)->id;

    patchJson("/api/v1/company/members/{$id}", ['role' => 'owner'], actingInCompany($owner, $company))->assertOk();
    expect(roleOf($company, $target))->toBe('owner');

    patchJson("/api/v1/company/members/{$id}", ['role' => 'admin'], actingInCompany($owner, $company))->assertOk();
    expect(roleOf($company, $target))->toBe('admin');
});

test('nobody can change their own role or disable themselves', function (string $role) {
    $company = makeCompany();
    memberOf($company, 'owner');
    $self = memberOf($company, $role);
    $id = membershipOf($company, $self)->id;

    patchJson("/api/v1/company/members/{$id}", ['role' => 'member'], actingInCompany($self, $company))->assertStatus(403);
    postJson("/api/v1/company/members/{$id}/disable", [], actingInCompany($self, $company))->assertStatus(403);

    expect(roleOf($company, $self))->toBe($role)->and(statusOf($company, $self))->toBe('active');
})->with(['owner', 'admin']);

test('a member and an external cannot change roles, disable or enable', function (string $role) {
    $company = makeCompany();
    memberOf($company, 'owner');
    $actor = memberOf($company, $role);
    $target = memberOf($company, 'member');
    $disabled = memberOf($company, 'member', [], 'disabled');

    patchJson('/api/v1/company/members/'.membershipOf($company, $target)->id, ['role' => 'external'], actingInCompany($actor, $company))->assertStatus(403);
    postJson('/api/v1/company/members/'.membershipOf($company, $target)->id.'/disable', [], actingInCompany($actor, $company))->assertStatus(403);
    postJson('/api/v1/company/members/'.membershipOf($company, $disabled)->id.'/enable', [], actingInCompany($actor, $company))->assertStatus(403);

    expect(roleOf($company, $target))->toBe('member')->and(statusOf($company, $disabled))->toBe('disabled');
})->with(['member', 'external']);

/*
| The last-owner rule. Through the API an owner never acts on their own membership (policy), so
| the guard is reached when the acting owner's own row changes while the request is in flight:
| exactly the race it exists for (inventory P-10). The tests change the database under the code
| at the moment the guard re-reads the target under its lock (the P1-01 F1 technique).
*/

/** When the guard re-reads the target (its second retrieval in the request), run $sideEffect. */
function onGuardReread(string $targetId, Closure $sideEffect): void
{
    $seen = 0;
    Membership::retrieved(function (Membership $m) use ($targetId, $sideEffect, &$seen): void {
        if ($m->id === $targetId && ++$seen === 2) {
            $sideEffect();
        }
    });
}

test('the guard refuses to demote or disable the last active owner', function (string $change) {
    $company = makeCompany();
    $last = memberOf($company, 'owner');
    memberOf($company, 'admin');

    inCompany($company, fn () => app(OwnerGuard::class)->change(membershipOf($company, $last)->id, function (Membership $m) use ($change): void {
        if ($change === 'demote') {
            $m->role = CompanyRole::Admin;
        } else {
            $m->status = MembershipStatus::Disabled;
        }
    }));
})->with(['demote', 'disable'])->throws(LastOwner::class);

test('demoting the last active owner answers 409 last_owner', function () {
    $company = makeCompany();
    $actor = memberOf($company, 'owner');
    $target = memberOf($company, 'owner');
    $targetId = membershipOf($company, $target)->id;
    onGuardReread($targetId, fn () => inCompany($company, fn () => Membership::query()->where('user_id', $actor->id)->update(['role' => 'admin'])));

    patchJson("/api/v1/company/members/{$targetId}", ['role' => 'member'], actingInCompany($actor, $company))
        ->assertStatus(409)
        ->assertExactJson(['error' => ['code' => 'last_owner', 'message' => 'A company needs at least one active owner.']]);

    expect(roleOf($company, $target))->toBe('owner');
});

test('disabling the last active owner answers 409 last_owner', function () {
    $company = makeCompany();
    $actor = memberOf($company, 'owner');
    $target = memberOf($company, 'owner');
    $targetId = membershipOf($company, $target)->id;
    onGuardReread($targetId, fn () => inCompany($company, fn () => Membership::query()->where('user_id', $actor->id)->update(['status' => 'disabled'])));

    postJson("/api/v1/company/members/{$targetId}/disable", [], actingInCompany($actor, $company))->assertStatus(409);

    expect(statusOf($company, $target))->toBe('active');
});

test('a disabled owner does not count as an owner', function () {
    $company = makeCompany();
    $actor = memberOf($company, 'owner');
    $target = memberOf($company, 'owner');
    memberOf($company, 'owner', [], 'disabled');
    $targetId = membershipOf($company, $target)->id;
    onGuardReread($targetId, fn () => inCompany($company, fn () => Membership::query()->where('user_id', $actor->id)->update(['role' => 'admin'])));

    patchJson("/api/v1/company/members/{$targetId}", ['role' => 'admin'], actingInCompany($actor, $company))->assertStatus(409);
});

test('the guard counts owners from the database under its lock, not from values read earlier', function () {
    $company = makeCompany();
    $actor = memberOf($company, 'owner');
    $target = memberOf($company, 'owner');
    $targetId = membershipOf($company, $target)->id;
    // Before the request both are owners; the actor stops being one only after the guard has
    // locked and re-read. A count taken any earlier would still see two owners and allow it.
    onGuardReread($targetId, fn () => inCompany($company, fn () => Membership::query()->where('user_id', $actor->id)->update(['role' => 'member'])));

    patchJson("/api/v1/company/members/{$targetId}", ['role' => 'external'], actingInCompany($actor, $company))->assertStatus(409);

    expect(roleOf($company, $target))->toBe('owner');
});

test('disabling a membership leaves the account active and its tokens intact', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $target = memberOf($company, 'member');
    $target->createToken('web', ['*'], now()->addDays(30));

    postJson('/api/v1/company/members/'.membershipOf($company, $target)->id.'/disable', [], actingInCompany($owner, $company))->assertOk();

    expect($target->fresh()?->status->value)->toBe('active')
        ->and($target->tokens()->count())->toBe(1);
    // …but that company is closed to them at once (D8), while /me still works.
    $headers = actingInCompany($target, $company);
    getJson('/api/v1/company', $headers)->assertStatus(403);
    getJson('/api/v1/me', $headers)->assertOk();
});

test('enabling a disabled membership restores access', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $target = memberOf($company, 'member', [], 'disabled');
    getJson('/api/v1/company', actingInCompany($target, $company))->assertStatus(403);

    postJson('/api/v1/company/members/'.membershipOf($company, $target)->id.'/enable', [], actingInCompany($owner, $company))->assertOk();

    getJson('/api/v1/company', actingInCompany($target, $company))->assertOk();
});

test('a malformed member id answers 404, not a database error', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');

    patchJson('/api/v1/company/members/not-a-uuid', ['role' => 'member'], actingInCompany($owner, $company))->assertStatus(404);
});

/*
| P2-01 walk F8 (phase 1 behaviour found in the walk): a member whose ACCOUNT Prodmee disabled shows
| "Account disabled" next to their name; the membership status is unchanged. Exposed only to those who
| may list members. "Eligible in every way but one" for each refusal.
*/

test('an owner and an admin see accountDisabled for a member whose account Prodmee disabled; the membership stays active', function (string $role) {
    $company = makeCompany();
    $viewer = memberOf($company, $role);
    $person = memberOf($company, 'member', ['name' => 'Locked Out']);
    $person->forceFill(['status' => 'disabled'])->save();

    $row = getJson('/api/v1/company/members', actingInCompany($viewer, $company))->assertOk()
        ->collect('data')->firstWhere('user.name', 'Locked Out');

    expect(data_get($row, 'accountDisabled'))->toBeTrue()
        ->and(data_get($row, 'status'))->toBe('active');
})->with(['owner', 'admin', 'member']);

test('an external does not get the member list at all, so learns nothing of anyone\'s account', function () {
    $company = makeCompany();
    $external = memberOf($company, 'external');
    $person = memberOf($company);
    $person->forceFill(['status' => 'disabled'])->save();

    getJson('/api/v1/company/members', actingInCompany($external, $company))->assertForbidden();
});

test('a member of another company cannot learn it: same person, their own company\'s list only', function () {
    $a = makeCompany();
    $b = makeCompany();
    $locked = memberOf($a, 'member', ['name' => 'Only In A']);
    $locked->forceFill(['status' => 'disabled'])->save();
    $ownerB = memberOf($b, 'owner');

    $names = getJson('/api/v1/company/members', actingInCompany($ownerB, $b))->assertOk()->collect('data')->pluck('user.name');

    expect($names->all())->not->toContain('Only In A');
    getJson('/api/v1/company/members/'.membershipOf($a, $locked)->id.'/profile', actingInCompany($ownerB, $b))->assertNotFound();
});
