<?php

use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Invitation;
use App\Domain\Tenancy\Models\Membership;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;

/*
| Lookup and accept by link token (allowlist X11, setter S4; D5; ruling C1).
*/

beforeEach(fn () => Mail::fake());

/**
 * An owner invites $email with $role; returns the company, the inviter, the invitee account and
 * the token.
 *
 * @return array{0: Company, 1: User, 2: User, 3: string}
 */
function invited(string $role = 'member', string $email = 'invitee@example.test', string $inviterRole = 'owner'): array
{
    $company = makeCompany(['name' => 'Acme']);
    $owner = memberOf($company, 'owner', ['name' => 'Olga Owner']);
    $inviter = $inviterRole === 'owner' ? $owner : memberOf($company, $inviterRole, ['name' => 'Ivy Inviter']);
    postJson('/api/v1/company/invitations', ['email' => $email, 'name' => 'Ina Invitee', 'role' => $role], actingInCompany($inviter, $company))->assertStatus(201);
    $invitee = User::query()->where('email', $email)->sole();

    return [$company, $inviter, $invitee, lastInvitationToken()];
}

/**
 * @return array{error: array{code: string, message: string}}
 */
function invitationNotFound(): array
{
    return ['error' => ['code' => 'invitation_not_found', 'message' => 'This invitation link is not valid or has expired.']];
}

/** @return TestResponse<Response> */
function accept(User $user, string $token): TestResponse
{
    return postJson('/api/v1/invitations/accept', ['token' => $token], signedInHeaders($user));
}

test('the invited user accepts with the right token and becomes an active member with the invited role', function () {
    [$company, , $invitee, $token] = invited('admin');

    accept($invitee, $token)->assertOk()->assertExactJson(['data' => [
        'company' => ['id' => $company->id, 'name' => 'Acme'],
        'role' => 'admin',
    ]]);

    $membership = inCompany($company, fn () => Membership::query()->where('user_id', $invitee->id)->sole());
    expect($membership->role->value)->toBe('admin')->and($membership->status->value)->toBe('active');
    getJson('/api/v1/me/companies', signedInHeaders($invitee))->assertJsonPath('data.0.id', $company->id);
});

test('a signed-in user with a different email cannot accept, and nothing changes', function () {
    [$company, , , $token] = invited();
    $someoneElse = User::factory()->create(['email' => 'other@example.test']);

    accept($someoneElse, $token)
        ->assertStatus(403)
        ->assertExactJson(['error' => ['code' => 'invitation_email_mismatch', 'message' => 'This invitation was sent to a different email. Sign in with that email to accept it.']]);

    expect(inCompany($company, fn () => Membership::query()->where('user_id', $someoneElse->id)->exists()))->toBeFalse()
        ->and(inCompany($company, fn () => Invitation::query()->sole()->accepted_at))->toBeNull();
});

test('an expired invitation cannot be accepted', function () {
    [, , $invitee, $token] = invited();
    travel(15)->days();

    accept($invitee, $token)->assertStatus(404)->assertExactJson(invitationNotFound());
});

test('a revoked invitation cannot be accepted', function () {
    [$company, , $invitee, $token] = invited();
    inCompany($company, fn () => Invitation::query()->update(['revoked_at' => now()]));

    accept($invitee, $token)->assertStatus(404)->assertExactJson(invitationNotFound());
});

test('an invitation can be accepted once: the second accept answers 404', function () {
    [, , $invitee, $token] = invited();

    accept($invitee, $token)->assertOk();
    accept($invitee, $token)->assertStatus(404)->assertExactJson(invitationNotFound());
});

test('single use is enforced by the database update, not by the value read earlier', function () {
    [$company, , $invitee, $token] = invited();
    // Another request accepts it right after this one has read and checked the invitation.
    Invitation::retrieved(function (Invitation $loaded) use ($company): void {
        inCompany($company, fn () => Invitation::query()->whereKey($loaded->id)->update(['accepted_at' => now()]));
    });

    accept($invitee, $token)->assertStatus(404)->assertExactJson(invitationNotFound());
    expect(inCompany($company, fn () => Membership::query()->where('user_id', $invitee->id)->exists()))->toBeFalse();
});

test('accepting when already an active member keeps the membership unchanged', function () {
    [$company, , $invitee, $token] = invited('admin');
    addMember($company, $invitee, 'external');

    accept($invitee, $token)->assertOk()->assertJsonPath('data.role', 'external');

    expect(inCompany($company, fn () => Membership::query()->where('user_id', $invitee->id)->sole()->role->value))->toBe('external');
});

test('accepting onto a disabled membership answers 409 member_disabled and consumes nothing', function () {
    [$company, , $invitee, $token] = invited();
    addMember($company, $invitee, 'member', 'disabled');

    accept($invitee, $token)->assertStatus(409)->assertJsonPath('error.code', 'member_disabled');

    expect(inCompany($company, fn () => Invitation::query()->sole()->accepted_at))->toBeNull();
});

test('lookup returns company, role, inviter and expiry, and does not accept', function () {
    [$company, , $invitee, $token] = invited('external');

    postJson('/api/v1/invitations/lookup', ['token' => $token], signedInHeaders($invitee))
        ->assertOk()
        ->assertJsonPath('data.company', ['id' => $company->id, 'name' => 'Acme'])
        ->assertJsonPath('data.role', 'external')
        ->assertJsonPath('data.invitedBy.name', 'Olga Owner');

    expect(inCompany($company, fn () => Invitation::query()->sole()->accepted_at))->toBeNull();
});

test('lookup gives the same errors as accept', function () {
    [, , , $token] = invited();
    $someoneElse = User::factory()->create();

    postJson('/api/v1/invitations/lookup', ['token' => $token], signedInHeaders($someoneElse))->assertStatus(403);
    postJson('/api/v1/invitations/lookup', ['token' => str_repeat('a', 43)], signedInHeaders($someoneElse))->assertStatus(404)->assertExactJson(invitationNotFound());
});

test('an unknown, malformed, expired, used and revoked token give the same 404 body', function (string $case) {
    [$company, , $invitee, $token] = invited();
    $use = $token;
    match ($case) {
        'unknown' => $use = str_repeat('Z', 43),
        'malformed' => $use = "'; select 1;--",
        'expired' => travel(15)->days(),
        'used' => accept($invitee, $token)->assertOk(),
        'revoked' => inCompany($company, fn () => Invitation::query()->update(['revoked_at' => now()])),
        default => throw new LogicException($case),
    };

    accept($invitee, $use)->assertStatus(404)->assertExactJson(invitationNotFound());
})->with(['unknown', 'malformed', 'expired', 'used', 'revoked']);

test('accept and lookup need a token in the body and a signed-in user', function () {
    postJson('/api/v1/invitations/accept', ['token' => 'x'])->assertStatus(401);
    $user = User::factory()->create();
    postJson('/api/v1/invitations/accept', [], signedInHeaders($user))->assertStatus(422);
});

/*
| Ruling C1: the inviter's authority is re-checked at accept time.
*/

test('C1: an invitation from an inviter whose membership is now disabled cannot be accepted', function () {
    [$company, $inviter, $invitee, $token] = invited('member', 'invitee@example.test', 'admin');
    inCompany($company, fn () => Membership::query()->where('user_id', $inviter->id)->update(['status' => 'disabled']));

    accept($invitee, $token)->assertStatus(404)->assertExactJson(invitationNotFound());
    postJson('/api/v1/invitations/lookup', ['token' => $token], signedInHeaders($invitee))->assertStatus(404);
});

test('C1: a pending owner invitation dies when its inviter is demoted from owner', function () {
    [$company, $inviter, $invitee, $token] = invited('owner');
    memberOf($company, 'owner');
    inCompany($company, fn () => Membership::query()->where('user_id', $inviter->id)->update(['role' => 'admin']));

    accept($invitee, $token)->assertStatus(404)->assertExactJson(invitationNotFound());
});

test('C1: an invitation dies when its inviter is demoted from admin to member', function () {
    [$company, $inviter, $invitee, $token] = invited('external', 'invitee@example.test', 'admin');
    inCompany($company, fn () => Membership::query()->where('user_id', $inviter->id)->update(['role' => 'member']));

    accept($invitee, $token)->assertStatus(404)->assertExactJson(invitationNotFound());
});

test('C1: an invitation whose inviter is gone (invited_by null) cannot be accepted', function () {
    [$company, , $invitee, $token] = invited();
    inCompany($company, fn () => Invitation::query()->update(['invited_by' => null]));

    accept($invitee, $token)->assertStatus(404)->assertExactJson(invitationNotFound());
});

test('C1: the list flags an invitation whose inviter is no longer allowed, and a re-send by an owner revives it', function () {
    [$company, $inviter, $invitee] = invited('member', 'invitee@example.test', 'admin');
    $owner = inCompany($company, fn () => Membership::query()->where('role', 'owner')->sole());
    $ownerUser = User::query()->findOrFail($owner->user_id);
    inCompany($company, fn () => Membership::query()->where('user_id', $inviter->id)->update(['role' => 'member']));

    getJson('/api/v1/company/invitations', actingInCompany($ownerUser, $company))
        ->assertOk()
        ->assertJsonPath('data.0.inviterAllowed', false)
        ->assertJsonPath('data.0.invitedBy.name', 'Ivy Inviter');

    travel(11)->minutes();
    $id = inCompany($company, fn () => Invitation::query()->sole()->id);
    postJson("/api/v1/company/invitations/{$id}/resend", [], actingInCompany($ownerUser, $company))
        ->assertOk()
        ->assertJsonPath('data.inviterAllowed', true)
        ->assertJsonPath('data.invitedBy.name', 'Olga Owner');
    accept($invitee, lastInvitationToken())->assertOk();
});

test('an inviter who is still allowed works after a role change that keeps the right', function () {
    [$company, $inviter, $invitee, $token] = invited('member', 'invitee@example.test', 'admin');
    memberOf($company, 'owner');
    inCompany($company, fn () => Membership::query()->where('user_id', $inviter->id)->update(['role' => 'owner']));

    accept($invitee, $token)->assertOk();
});

test('an invitation to a suspended company cannot be accepted', function () {
    [$company, , $invitee, $token] = invited();
    $company->forceFill(['status' => 'suspended'])->save();

    accept($invitee, $token)->assertStatus(404)->assertExactJson(invitationNotFound());
});
