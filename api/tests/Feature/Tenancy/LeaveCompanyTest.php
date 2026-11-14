<?php

use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Platform\Models\Notification;
use App\Domain\Tenancy\Models\Membership;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/*
| P1-07 D6, TD-022: anyone may leave a company, except its last active owner. The remaining owners
| are told; the company records it. Afterwards the company is refused like any other.
*/

test('a member, an admin and an external can leave; the company records it and the owners are told', function (string $role) {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $leaver = memberOf($company, $role, ['name' => 'Leaving Person']);
    $headers = actingInCompany($leaver, $company);

    postJson('/api/v1/company/leave', [], $headers)->assertNoContent();
    expect(inCompany($company, fn () => Membership::query()->where('user_id', $leaver->id)->exists()))->toBeFalse()
        ->and(inCompany($company, fn () => CompanyActivity::query()->where('event', 'member.left')->value('actor_id')))->toBe($leaver->id)
        ->and(Notification::query()->where('user_id', $owner->id)->where('type', 'member_left')->value('actor_id'))->toBe($leaver->id);

    app('auth')->forgetGuards();
    getJson('/api/v1/company', $headers)->assertStatus(403)->assertJsonPath('error.code', 'company_access_denied');
})->with(['member', 'admin', 'external']);

test('an owner can leave while another active owner remains; the last active owner cannot', function () {
    $company = makeCompany();
    $first = memberOf($company, 'owner');
    $second = memberOf($company, 'owner');
    memberOf($company, 'owner', [], 'disabled');

    postJson('/api/v1/company/leave', [], actingInCompany($first, $company))->assertNoContent();
    // A disabled owner does not count: the second is now the last active owner.
    postJson('/api/v1/company/leave', [], actingInCompany($second, $company))->assertStatus(409)->assertJsonPath('error.code', 'last_owner');
    expect(inCompany($company, fn () => Membership::query()->where('user_id', $second->id)->exists()))->toBeTrue();
});

test('leaving needs a company, and only removes your own membership', function () {
    $company = makeCompany();
    memberOf($company, 'owner');
    $member = memberOf($company, 'member');
    $other = memberOf($company, 'member');

    postJson('/api/v1/company/leave', [], signedInHeaders($member))->assertStatus(403);
    postJson('/api/v1/company/leave', [], actingInCompany($member, $company))->assertNoContent();
    expect(inCompany($company, fn () => Membership::query()->where('user_id', $other->id)->exists()))->toBeTrue();
});
