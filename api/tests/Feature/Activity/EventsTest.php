<?php

use App\Domain\Identity\Jobs\SendLoginCode;
use App\Domain\Identity\Mail\LoginCodeMail;
use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\AccountActivity;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\PendingCommand;

use function Pest\Laravel\artisan;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;
use function Pest\Laravel\travel;
use function Pest\Laravel\withoutExceptionHandling;

/*
| Every D3 event is recorded once, with the right actor and properties (P1-05 S2). Activity rows are
| read here through the models only to check them; the app reads them through the read service.
*/

pest()->use(RefreshDatabase::class);

afterEach(fn () => clearStoragePrefixes('company-files/'));

/** @param  array<string, mixed>  $options */
function eventsArtisan(string $command, array $options): PendingCommand
{
    $pending = artisan($command, $options);
    assert($pending instanceof PendingCommand);

    return $pending;
}

function eventsIssueCode(string $email): string
{
    Mail::fake();
    SendLoginCode::dispatch($email);
    $code = null;
    Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $mail) use (&$code) {
        $code = $mail->code;

        return true;
    });

    return (string) $code;
}

/** @return list<array{event: string, actor_id: string|null, properties: array<string, mixed>}> */
function accountRows(User $user): array
{
    /** @var list<array{event: string, actor_id: string|null, properties: array<string, mixed>}> */
    return AccountActivity::query()->where('user_id', $user->id)->orderBy('created_at')->orderBy('id')->get()
        ->map(fn (AccountActivity $a) => ['event' => $a->event, 'actor_id' => $a->actor_id, 'properties' => $a->properties])->values()->all();
}

/** @return list<array{event: string, actor_id: string|null, subject_type: string|null, properties: array<string, mixed>}> */
function companyRows(Company $company): array
{
    /** @var list<array{event: string, actor_id: string|null, subject_type: string|null, properties: array<string, mixed>}> */
    return inCompany($company, fn () => CompanyActivity::query()->orderBy('created_at')->orderBy('id')->get()
        ->map(fn (CompanyActivity $a) => ['event' => $a->event, 'actor_id' => $a->actor_id, 'subject_type' => $a->subject_type, 'properties' => $a->properties])->values()->all());
}

test('signing in records auth.signed_in; a wrong code records auth.sign_in_failed for that account; an unknown email records nothing', function () {
    $user = User::factory()->create(['email' => 'ana@example.test']);
    $code = eventsIssueCode('ana@example.test');

    postJson('/api/v1/auth/login', ['email' => 'ana@example.test', 'code' => $code === '000000' ? '000001' : '000000'])->assertStatus(422);
    postJson('/api/v1/auth/login', ['email' => 'ana@example.test', 'code' => $code])->assertOk();
    postJson('/api/v1/auth/login', ['email' => 'nobody@example.test', 'code' => '123456'])->assertStatus(422);
    // An existing account with no live code: refused, and nothing recorded (inventory I1).
    User::factory()->create(['email' => 'nocode@example.test']);
    postJson('/api/v1/auth/login', ['email' => 'nocode@example.test', 'code' => '123456'])->assertStatus(422);

    expect(accountRows($user))->toBe([
        ['event' => 'auth.sign_in_failed', 'actor_id' => null, 'properties' => ['reason' => 'wrong_code']],
        // The sign-in's token id, and nothing else (P1-07, TD-032: history shows its device while it exists).
        ['event' => 'auth.signed_in', 'actor_id' => $user->id, 'properties' => ['token_id' => $user->tokens()->value('id')]],
    ])->and(AccountActivity::query()->count())->toBe(2);
});

test('every refused sign-in leaves its record in the database after the 422 (walk W6)', function () {
    $user = User::factory()->create(['email' => 'ana@example.test']);
    // Read straight from the table after each response: a record written and then rolled back
    // by the failure would not be here.
    $failures = fn (): array => DB::table('account_activity')->where('user_id', $user->id)
        ->where('event', 'auth.sign_in_failed')->orderBy('created_at')->orderBy('id')->pluck('properties')
        ->map(fn ($p) => json_decode(is_string($p) ? $p : '{}', true))->all();

    // A wrong code.
    $code = eventsIssueCode('ana@example.test');
    postJson('/api/v1/auth/login', ['email' => 'ana@example.test', 'code' => $code === '000000' ? '000001' : '000000'])->assertStatus(422);
    expect($failures())->toBe([['reason' => 'wrong_code']]);

    // The right code signs in; the same code again is no longer valid (W6: used, or consumed by a
    // sign-in that then failed).
    postJson('/api/v1/auth/login', ['email' => 'ana@example.test', 'code' => $code])->assertOk();
    app('auth')->forgetGuards();
    postJson('/api/v1/auth/login', ['email' => 'ana@example.test', 'code' => $code])->assertStatus(422);
    expect($failures())->toBe([['reason' => 'wrong_code'], ['reason' => 'code_not_valid']]);

    // An expired code.
    $code = eventsIssueCode('ana@example.test');
    travel(11)->minutes();
    postJson('/api/v1/auth/login', ['email' => 'ana@example.test', 'code' => $code])->assertStatus(422);
    expect(array_column($failures(), 'reason'))->toBe(['wrong_code', 'code_not_valid', 'expired']);

    // Long after any code (no code issued in the last 10 minutes): refused, and nothing recorded,
    // so nobody can write to someone's history without first sending them a code (I1).
    travel(11)->minutes();
    DB::table('login_codes')->where('email', 'ana@example.test')->update(['consumed_at' => now()]);
    postJson('/api/v1/auth/login', ['email' => 'ana@example.test', 'code' => '123456'])->assertStatus(422);
    expect($failures())->toHaveCount(3);
});

test('the fifth wrong code records auth.locked', function () {
    $user = User::factory()->create(['email' => 'ana@example.test']);
    $code = eventsIssueCode('ana@example.test');
    foreach (range(1, 5) as $i) {
        postJson('/api/v1/auth/login', ['email' => 'ana@example.test', 'code' => $code === '000000' ? '000001' : '000000'])->assertStatus(422);
    }

    // A sixth try on the locked code is refused and records nothing more.
    postJson('/api/v1/auth/login', ['email' => 'ana@example.test', 'code' => $code])->assertStatus(422);

    $events = array_column(accountRows($user), 'event');
    expect(array_count_values($events))->toBe(['auth.sign_in_failed' => 5, 'auth.locked' => 1]);
});

test('signing out, disabling an account, creating a company each record their event', function () {
    $user = User::factory()->create(['email' => 'ana@example.test']);
    postJson('/api/v1/auth/logout', [], signedInHeaders($user))->assertNoContent();
    $user->createToken('web');
    eventsArtisan('user:disable', ['--email' => 'ana@example.test'])->assertSuccessful();

    expect(accountRows($user))->toBe([
        ['event' => 'auth.signed_out', 'actor_id' => $user->id, 'properties' => []],
        ['event' => 'auth.disabled', 'actor_id' => null, 'properties' => ['tokens_revoked' => 1]],
    ]);

    $owner = User::factory()->create(['email' => 'owner@example.test']);
    eventsArtisan('company:create', ['--name' => 'Acme', '--owner-email' => 'owner@example.test'])->assertSuccessful();
    $company = Company::query()->where('name', 'Acme')->firstOrFail();
    expect(companyRows($company))->toBe([['event' => 'company.created', 'actor_id' => null, 'subject_type' => 'user', 'properties' => []]]);
});

test('settings changes record the changed fields only; logo set and removed are recorded', function () {
    $company = makeCompany(['name' => 'Acme']);
    $owner = memberOf($company, 'owner');

    patchJson('/api/v1/company', ['name' => 'Acme', 'defaultCurrency' => 'MXN'], actingInCompany($owner, $company))->assertOk();
    patchJson('/api/v1/company', ['name' => 'Acme'], actingInCompany($owner, $company))->assertOk();

    $bytes = fixtureImage('logo.png');
    /** @var array{id: string, url: string, fields: array<string, string>} $ticket */
    $ticket = postJson('/api/v1/company/logo/uploads', ['contentType' => 'image/png', 'sizeBytes' => strlen($bytes)], actingInCompany($owner, $company))->json('data');
    postUploadForm($ticket['url'], $ticket['fields'], $bytes, 'image/png');
    postJson("/api/v1/company/logo/uploads/{$ticket['id']}/confirm", [], actingInCompany($owner, $company))->assertStatus(202);
    deleteJson('/api/v1/company/logo', [], actingInCompany($owner, $company))->assertNoContent();

    expect(companyRows($company))->toBe([
        ['event' => 'company.settings_changed', 'actor_id' => $owner->id, 'subject_type' => 'company', 'properties' => ['fields' => ['default_currency']]],
        ['event' => 'company.logo_changed', 'actor_id' => $owner->id, 'subject_type' => 'company', 'properties' => ['change' => 'set']],
        ['event' => 'company.logo_changed', 'actor_id' => $owner->id, 'subject_type' => 'company', 'properties' => ['change' => 'removed']],
    ]);
});

test('invite, resend, revoke and accept are recorded with the right actor', function () {
    Mail::fake();
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $admin = memberOf($company, 'admin');

    $first = postJson('/api/v1/company/invitations', ['email' => 'lucia@example.test', 'name' => 'Lucía', 'role' => 'member'], actingInCompany($owner, $company))->json('data.id');
    assert(is_string($first));
    travel(11)->minutes();
    postJson("/api/v1/company/invitations/{$first}/resend", [], actingInCompany($admin, $company))->assertOk();
    postJson("/api/v1/company/invitations/{$first}/revoke", [], actingInCompany($owner, $company))->assertOk();
    postJson('/api/v1/company/invitations', ['email' => 'lucia@example.test', 'name' => 'Lucía', 'role' => 'admin'], actingInCompany($owner, $company))->assertCreated();
    $token = lastInvitationToken();
    $lucia = User::query()->where('email', 'lucia@example.test')->firstOrFail();
    postJson('/api/v1/invitations/accept', ['token' => $token], signedInHeaders($lucia))->assertOk();

    expect(array_map(fn ($r) => [$r['event'], $r['actor_id'], $r['properties']], companyRows($company)))->toBe([
        ['invitation.created', $owner->id, ['role' => 'member']],
        ['invitation.resent', $admin->id, ['role' => 'member']],
        ['invitation.revoked', $owner->id, ['role' => 'member']],
        ['invitation.created', $owner->id, ['role' => 'admin']],
        ['invitation.accepted', $lucia->id, ['role' => 'admin']],
    ]);
});

test('role changes record from and to; disable and enable are recorded', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $member = memberOf($company, 'member');
    $id = membershipOf($company, $member)->id;

    patchJson("/api/v1/company/members/{$id}", ['role' => 'admin'], actingInCompany($owner, $company))->assertOk();
    postJson("/api/v1/company/members/{$id}/disable", [], actingInCompany($owner, $company))->assertOk();
    postJson("/api/v1/company/members/{$id}/enable", [], actingInCompany($owner, $company))->assertOk();

    // jsonb stores keys in its own order (by length, then name), hence toEqual.
    expect(array_map(fn ($r) => [$r['event'], $r['actor_id'], $r['subject_type'], $r['properties']], companyRows($company)))->toEqual([
        ['member.role_changed', $owner->id, 'membership', ['from' => 'member', 'to' => 'admin']],
        ['member.disabled', $owner->id, 'membership', []],
        ['member.enabled', $owner->id, 'membership', []],
    ]);
});

test('if the record cannot be written, the change itself rolls back (activity is in the action\'s transaction)', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $member = memberOf($company, 'member');
    $id = membershipOf($company, $member)->id;
    // Make every company_activity insert fail, inside this test's own transaction (rolled back
    // afterwards). The function is the append-only one, so the error is SQLSTATE 42501.
    DB::unprepared('CREATE TRIGGER test_refuse_insert BEFORE INSERT ON company_activity FOR EACH ROW EXECUTE FUNCTION prodmee_refuse_change()');

    withoutExceptionHandling();
    expect(fn () => patchJson("/api/v1/company/members/{$id}", ['role' => 'admin'], actingInCompany($owner, $company)))
        ->toThrow(QueryException::class);
    expect(membershipOf($company, $member)->fresh()?->role->value)->toBe('member');
});

test('a refused change under the last-owner guard records nothing', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $id = membershipOf($company, $owner)->id;
    $otherOwner = memberOf($company, 'owner');
    postJson('/api/v1/company/members/'.membershipOf($company, $otherOwner)->id.'/disable', [], actingInCompany($owner, $company))->assertOk();
    $before = count(companyRows($company));

    // Now $owner is the last active owner; demoting them is refused, and nothing is recorded.
    patchJson("/api/v1/company/members/{$id}", ['role' => 'member'], actingInCompany($owner, $company))->assertStatus(403);
    expect(count(companyRows($company)))->toBe($before);
});

test('a profile save records profile.visibility_changed only when visibility changes', function () {
    $user = User::factory()->create();
    $profile = ['displayName' => 'Ana', 'headline' => null, 'bio' => null, 'availability' => null, 'visibility' => 'private',
        'languages' => [], 'skills' => [], 'links' => [], 'roles' => [], 'locations' => [], 'credits' => []];

    putJson('/api/v1/me/profile', $profile, signedInHeaders($user))->assertOk();
    putJson('/api/v1/me/profile', ['visibility' => 'public'] + $profile, signedInHeaders($user))->assertOk();
    putJson('/api/v1/me/profile', ['visibility' => 'public', 'headline' => 'Producer'] + $profile, signedInHeaders($user))->assertOk();

    expect(accountRows($user))->toEqual([
        ['event' => 'profile.visibility_changed', 'actor_id' => $user->id, 'properties' => ['from' => 'private', 'to' => 'public']],
    ]);
});
