<?php

use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\Jobs\SendInvitation;
use App\Domain\Tenancy\Mail\InvitationMail;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Invitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;

/*
| Invitations: create, list, resend, revoke, limits (P1-02, D5, P9 = A, P10 = A, ruling C1).
*/

beforeEach(fn () => Mail::fake());

/** @return array{0: Company, 1: User} */
function companyWithOwner(): array
{
    $company = makeCompany(['name' => 'Acme']);

    return [$company, memberOf($company, 'owner', ['name' => 'Olga Owner'])];
}

/**
 * @param  array<string, string>  $body
 * @return TestResponse<Response>
 */
function invite(User $actor, Company $company, array $body): TestResponse
{
    return postJson('/api/v1/company/invitations', $body + ['name' => 'New Person', 'role' => 'member'], actingInCompany($actor, $company));
}

function invitationFor(Company $company, string $email): Invitation
{
    return inCompany($company, fn () => Invitation::query()->where('email', $email)->latest('created_at')->firstOrFail());
}

test('inviting a new email creates an invited account and a live invitation, and sends one mail', function () {
    [$company, $owner] = companyWithOwner();

    invite($owner, $company, ['email' => 'New@Example.test', 'name' => 'Nia New', 'role' => 'admin'])
        ->assertStatus(201)
        ->assertJsonPath('data.email', 'new@example.test')
        ->assertJsonPath('data.role', 'admin')
        ->assertJsonPath('data.invitedBy.name', 'Olga Owner')
        ->assertJsonPath('data.inviterAllowed', true);

    $account = User::query()->where('email', 'new@example.test')->sole();
    expect($account->status->value)->toBe('invited')->and($account->name)->toBe('Nia New');
    $invitation = invitationFor($company, 'new@example.test');
    expect($invitation->isLive())->toBeTrue()
        ->and($invitation->send_count)->toBe(1)
        ->and($invitation->token_hash)->toHaveLength(64)
        ->and($invitation->expires_at->between(now()->addDays(14)->subMinute(), now()->addDays(14)->addMinute()))->toBeTrue();
    Mail::assertSent(InvitationMail::class, 1);
    Mail::assertSent(InvitationMail::class, fn (InvitationMail $m) => $m->hasTo('new@example.test'));
});

test('inviting an email that has an account answers the same and creates no account', function () {
    [$company, $owner] = companyWithOwner();
    User::factory()->create(['email' => 'known@example.test', 'name' => 'Real Name']);
    $accounts = User::query()->count();

    $known = invite($owner, $company, ['email' => 'known@example.test', 'name' => 'Typed Name'])->assertStatus(201)->json('data');
    $new = invite($owner, $company, ['email' => 'unknown@example.test', 'name' => 'Typed Name'])->assertStatus(201)->json('data');

    expect(User::query()->count())->toBe($accounts + 1)
        ->and(User::query()->where('email', 'known@example.test')->value('name'))->toBe('Real Name');
    // Identical apart from the invitation's own id, email and expiry instant.
    assert(is_array($known) && is_array($new));
    $strip = fn (array $d) => array_diff_key($d, array_flip(['id', 'email', 'expiresAt']));
    expect(json_encode($strip($known)))->toBe(json_encode($strip($new)))
        ->and(json_encode($known))->not->toContain('Real Name');
});

test('inviting a disabled account answers the same and sends no mail', function () {
    [$company, $owner] = companyWithOwner();
    User::factory()->disabled()->create(['email' => 'gone@example.test']);

    invite($owner, $company, ['email' => 'gone@example.test'])->assertStatus(201);

    Mail::assertNothingSent();
    expect(invitationFor($company, 'gone@example.test')->token_hash)->toBeNull();
});

test('inviting an active member answers 409 already_member', function () {
    [$company, $owner] = companyWithOwner();
    memberOf($company, 'member', ['email' => 'in@example.test']);

    invite($owner, $company, ['email' => 'in@example.test'])->assertStatus(409)->assertJsonPath('error.code', 'already_member');
});

test('inviting a disabled member answers 409 member_disabled', function () {
    [$company, $owner] = companyWithOwner();
    memberOf($company, 'member', ['email' => 'off@example.test'], 'disabled');

    invite($owner, $company, ['email' => 'off@example.test'])->assertStatus(409)->assertJsonPath('error.code', 'member_disabled');
});

test('inviting an email with a live invitation answers 409 invitation_pending', function () {
    [$company, $owner] = companyWithOwner();
    invite($owner, $company, ['email' => 'twice@example.test'])->assertStatus(201);

    invite($owner, $company, ['email' => 'twice@example.test'])->assertStatus(409)->assertJsonPath('error.code', 'invitation_pending');
});

test('the same email can be invited by two companies', function () {
    [$a, $ownerA] = companyWithOwner();
    [$b, $ownerB] = companyWithOwner();

    invite($ownerA, $a, ['email' => 'both@example.test'])->assertStatus(201);
    invite($ownerB, $b, ['email' => 'both@example.test'])->assertStatus(201);
});

test('an admin cannot invite an owner; an owner can', function () {
    [$company, $owner] = companyWithOwner();
    $admin = memberOf($company, 'admin');

    invite($admin, $company, ['email' => 'boss@example.test', 'role' => 'owner'])->assertStatus(403);
    invite($admin, $company, ['email' => 'staff@example.test', 'role' => 'admin'])->assertStatus(201);
    invite($owner, $company, ['email' => 'boss@example.test', 'role' => 'owner'])->assertStatus(201);
});

test('a member and an external cannot list, create, resend or revoke invitations', function (string $role) {
    [$company, $owner] = companyWithOwner();
    invite($owner, $company, ['email' => 'x@example.test'])->assertStatus(201);
    $id = invitationFor($company, 'x@example.test')->id;
    $actor = memberOf($company, $role);

    getJson('/api/v1/company/invitations', actingInCompany($actor, $company))->assertStatus(403);
    invite($actor, $company, ['email' => 'y@example.test'])->assertStatus(403);
    postJson("/api/v1/company/invitations/{$id}/resend", [], actingInCompany($actor, $company))->assertStatus(403);
    postJson("/api/v1/company/invitations/{$id}/revoke", [], actingInCompany($actor, $company))->assertStatus(403);
    expect(invitationFor($company, 'x@example.test')->isLive())->toBeTrue();
})->with(['member', 'external']);

test('an admin cannot resend or revoke an owner invitation', function () {
    [$company, $owner] = companyWithOwner();
    $admin = memberOf($company, 'admin');
    invite($owner, $company, ['email' => 'boss@example.test', 'role' => 'owner'])->assertStatus(201);
    $id = invitationFor($company, 'boss@example.test')->id;
    travel(11)->minutes();

    postJson("/api/v1/company/invitations/{$id}/resend", [], actingInCompany($admin, $company))->assertStatus(403);
    postJson("/api/v1/company/invitations/{$id}/revoke", [], actingInCompany($admin, $company))->assertStatus(403);
});

test('the token is stored only as a hash and the queued job payload holds no token or email', function () {
    Queue::fake();
    [$company, $owner] = companyWithOwner();
    invite($owner, $company, ['email' => 'q@example.test'])->assertStatus(201);

    Queue::assertPushed(SendInvitation::class, function (SendInvitation $job) use ($company) {
        $payload = serialize($job);

        return $job->companyId() === $company->id && ! str_contains($payload, 'q@example.test');
    });
    // The token is generated inside the job, which has not run.
    expect(invitationFor($company, 'q@example.test')->token_hash)->toBeNull();
});

test('the stored hash is the SHA-256 of the mailed token, and the token never appears in the database', function () {
    [$company, $owner] = companyWithOwner();
    invite($owner, $company, ['email' => 'h@example.test'])->assertStatus(201);
    $token = lastInvitationToken();

    expect(invitationFor($company, 'h@example.test')->token_hash)->toBe(hash('sha256', $token));
    $dump = json_encode(DB::table('invitations')->get());
    expect($dump)->not->toContain($token);
});

test('the 31st send in an hour for one company answers 429; another company is unaffected', function () {
    [$company, $owner] = companyWithOwner();
    [$other, $otherOwner] = companyWithOwner();
    foreach (range(1, 30) as $n) {
        invite($owner, $company, ['email' => "p{$n}@example.test"])->assertStatus(201);
    }

    invite($owner, $company, ['email' => 'p31@example.test'])
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'rate_limited')
        ->assertHeader('Retry-After');
    invite($otherOwner, $other, ['email' => 'p31@example.test'])->assertStatus(201);
});

test('a resend within 10 minutes of the last send answers 429', function () {
    [$company, $owner] = companyWithOwner();
    invite($owner, $company, ['email' => 'r@example.test'])->assertStatus(201);
    $id = invitationFor($company, 'r@example.test')->id;

    postJson("/api/v1/company/invitations/{$id}/resend", [], actingInCompany($owner, $company))->assertStatus(429);
    travel(11)->minutes();
    postJson("/api/v1/company/invitations/{$id}/resend", [], actingInCompany($owner, $company))->assertOk();
});

test('resend issues a new token, extends expiry by 14 days, makes the resender the inviter, and the old link no longer works', function () {
    [$company, $owner] = companyWithOwner();
    $admin = memberOf($company, 'admin', ['name' => 'Adam Admin']);
    invite($owner, $company, ['email' => 'r@example.test'])->assertStatus(201);
    $oldToken = lastInvitationToken();
    $id = invitationFor($company, 'r@example.test')->id;
    travel(3)->days();

    postJson("/api/v1/company/invitations/{$id}/resend", [], actingInCompany($admin, $company))
        ->assertOk()
        ->assertJsonPath('data.invitedBy.name', 'Adam Admin');
    $newToken = lastInvitationToken();

    $invitation = invitationFor($company, 'r@example.test');
    expect($newToken)->not->toBe($oldToken)
        ->and($invitation->token_hash)->toBe(hash('sha256', $newToken))
        ->and($invitation->send_count)->toBe(2)
        ->and($invitation->expires_at->between(now()->addDays(14)->subMinute(), now()->addDays(14)->addMinute()))->toBeTrue();
    $invitee = User::query()->where('email', 'r@example.test')->sole();
    postJson('/api/v1/invitations/accept', ['token' => $oldToken], signedInHeaders($invitee))->assertStatus(404);
    postJson('/api/v1/invitations/accept', ['token' => $newToken], signedInHeaders($invitee))->assertOk();
});

test('revoke closes the invitation and its link no longer works', function () {
    [$company, $owner] = companyWithOwner();
    invite($owner, $company, ['email' => 'v@example.test'])->assertStatus(201);
    $token = lastInvitationToken();
    $id = invitationFor($company, 'v@example.test')->id;

    postJson("/api/v1/company/invitations/{$id}/revoke", [], actingInCompany($owner, $company))->assertOk();
    postJson("/api/v1/company/invitations/{$id}/revoke", [], actingInCompany($owner, $company))->assertStatus(409)->assertJsonPath('error.code', 'invitation_closed');
    postJson("/api/v1/company/invitations/{$id}/resend", [], actingInCompany($owner, $company))->assertStatus(409);

    $invitee = User::query()->where('email', 'v@example.test')->sole();
    postJson('/api/v1/invitations/accept', ['token' => $token], signedInHeaders($invitee))->assertStatus(404);
    expect(getJson('/api/v1/company/invitations', actingInCompany($owner, $company))->json('data'))->toBe([]);
});

test('the list shows live invitations with expiry and inviter flags', function () {
    [$company, $owner] = companyWithOwner();
    invite($owner, $company, ['email' => 'l1@example.test'])->assertStatus(201);
    invite($owner, $company, ['email' => 'l2@example.test'])->assertStatus(201);
    inCompany($company, fn () => Invitation::query()->where('email', 'l2@example.test')->update(['expires_at' => now()->subDay()]));

    $list = getJson('/api/v1/company/invitations', actingInCompany($owner, $company))->assertOk();

    expect($list->json('data.*.email'))->toBe(['l1@example.test', 'l2@example.test'])
        ->and($list->json('data.*.expired'))->toBe([false, true])
        ->and($list->json('data.*.inviterAllowed'))->toBe([true, true])
        ->and($list->json('meta.nextCursor'))->toBeNull();
});
