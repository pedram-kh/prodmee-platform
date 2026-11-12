<?php

use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanySettings;
use App\Domain\Tenancy\Models\Invitation;
use App\Domain\Tenancy\Models\Membership;
use Illuminate\Support\Facades\Mail;

use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
| The tenancy suite (07-TESTING, D10): a user of company B, sending X-Company: B, cannot list, read,
| update or delete company A's rows. Each attempt on A's row is a 404 and leaves it unchanged.
*/

/** @return array{0: Company, 1: Company, 2: User, 3: Membership} */
function twoCompanies(): array
{
    $a = makeCompany(['name' => 'Company A']);
    $b = makeCompany(['name' => 'Company B']);
    $inA = memberOf($a, 'member', ['name' => 'Only In A']);
    memberOf($a, 'owner');
    $ownerB = memberOf($b, 'owner');

    return [$a, $b, $ownerB, membershipOf($a, $inA)];
}

test('members: company B cannot list company A\'s members', function () {
    [, $b, $ownerB] = twoCompanies();

    $names = getJson('/api/v1/company/members', actingInCompany($ownerB, $b))->assertOk()->collect('data')->pluck('user.name');

    expect($names->all())->toBe([$ownerB->name])->and($names)->not->toContain('Only In A');
});

test('members: company B cannot read, update, disable or enable a member of company A', function (string $method, string $suffix, array $body) {
    [$a, $b, $ownerB, $memberA] = twoCompanies();

    $response = match ($method) {
        'patch' => patchJson("/api/v1/company/members/{$memberA->id}{$suffix}", $body, actingInCompany($ownerB, $b)),
        default => postJson("/api/v1/company/members/{$memberA->id}{$suffix}", $body, actingInCompany($ownerB, $b)),
    };

    $response->assertStatus(404)->assertExactJson(['error' => ['code' => 'not_found', 'message' => 'Not found.']]);
    $after = inCompany($a, fn () => Membership::query()->findOrFail($memberA->id));
    expect($after->role->value)->toBe('member')->and($after->status->value)->toBe('active');
})->with([
    'update role' => ['patch', '', ['role' => 'owner']],
    'disable' => ['post', '/disable', []],
    'enable' => ['post', '/enable', []],
]);

test('settings: company B sees and edits only its own company', function () {
    [$a, $b, $ownerB] = twoCompanies();

    getJson('/api/v1/company', actingInCompany($ownerB, $b))->assertOk()->assertJsonPath('data.id', $b->id);
    patchJson('/api/v1/company', ['name' => 'Renamed', 'defaultCurrency' => 'USD'], actingInCompany($ownerB, $b))->assertOk();

    expect($a->fresh()?->name)->toBe('Company A');
    inCompany($a, fn () => expect(CompanySettings::query()->sole()->default_currency)->toBe('EUR'));
});

test('settings: company B cannot reach company A by naming it in X-Company', function () {
    [$a, , $ownerB] = twoCompanies();

    getJson('/api/v1/company', actingInCompany($ownerB, $a))->assertStatus(403)->assertJsonPath('error.code', 'company_access_denied');
    patchJson('/api/v1/company', ['name' => 'Hijacked'], actingInCompany($ownerB, $a))->assertStatus(403);

    expect($a->fresh()?->name)->toBe('Company A');
});

test('the same user, member of both companies, sees only the company named in X-Company', function () {
    [$a, $b, $ownerB] = twoCompanies();
    addMember($a, $ownerB, 'admin');

    $inB = getJson('/api/v1/company/members', actingInCompany($ownerB, $b))->assertOk()->collect('data')->pluck('user.name');
    $inA = getJson('/api/v1/company/members', actingInCompany($ownerB, $a))->assertOk()->collect('data')->pluck('user.name');

    expect($inB->all())->toBe([$ownerB->name])
        ->and($inA)->toContain('Only In A')
        ->and($inA)->toHaveCount(3);
    // A member id of A, used with X-Company: B, is still 404 for that same user.
    $memberA = inCompany($a, fn () => Membership::query()->whereHas('company', fn ($q) => $q->where('name', 'Company A'))->where('role', 'member')->firstOrFail());
    patchJson("/api/v1/company/members/{$memberA->id}", ['role' => 'external'], actingInCompany($ownerB, $b))->assertStatus(404);
});

test('invitations: company B cannot list company A\'s invitations', function () {
    Mail::fake();
    [$a, $b, $ownerB] = twoCompanies();
    $ownerA = inCompany($a, fn () => Membership::query()->where('role', 'owner')->sole());
    postJson('/api/v1/company/invitations', ['email' => 'secret@example.test', 'name' => 'S', 'role' => 'member'], actingInCompany(User::query()->findOrFail($ownerA->user_id), $a))->assertStatus(201);

    getJson('/api/v1/company/invitations', actingInCompany($ownerB, $b))->assertOk()->assertExactJson(['data' => [], 'meta' => ['nextCursor' => null]]);
});

test('invitations: company B cannot resend or revoke an invitation of company A', function (string $action) {
    Mail::fake();
    [$a, $b, $ownerB] = twoCompanies();
    $ownerA = inCompany($a, fn () => Membership::query()->where('role', 'owner')->sole());
    postJson('/api/v1/company/invitations', ['email' => 'secret@example.test', 'name' => 'S', 'role' => 'member'], actingInCompany(User::query()->findOrFail($ownerA->user_id), $a))->assertStatus(201);
    $invitation = inCompany($a, fn () => Invitation::query()->sole());
    Pest\Laravel\travel(11)->minutes();

    postJson("/api/v1/company/invitations/{$invitation->id}/{$action}", [], actingInCompany($ownerB, $b))
        ->assertStatus(404)
        ->assertExactJson(['error' => ['code' => 'not_found', 'message' => 'Not found.']]);

    $after = inCompany($a, fn () => Invitation::query()->sole());
    expect($after->isLive())->toBeTrue()
        ->and($after->send_count)->toBe(1)
        ->and($after->token_hash)->toBe($invitation->token_hash);
})->with(['resend', 'revoke']);
