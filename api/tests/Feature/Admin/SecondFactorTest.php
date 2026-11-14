<?php

use App\Domain\Identity\Models\PersonalAccessToken;
use App\Domain\Identity\Models\RecoveryCode;
use App\Domain\Identity\Models\SecondFactor;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\Totp;
use App\Domain\Platform\Models\AccountActivity;
use App\Domain\Platform\Models\PlatformActivity;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;

/*
| P1-07 D5 and C1: the platform admin's second factor. Enrolment only in an operator's window; the
| secret once; a pass bound to the token that entered the code, 12 hours, step-up after 15 minutes;
| the attempt limit, the lockout and replay each one SQL statement, tested by changing the row under
| the code; recovery codes hashed and single use.
*/

function secondFactorOf(User $user): SecondFactor
{
    return SecondFactor::query()->where('user_id', $user->id)->firstOrFail();
}

function passedAt(string $tokenId): mixed
{
    return PersonalAccessToken::query()->whereKey($tokenId)->value('second_factor_at');
}

test('enrolment works only while an operator has opened it, and the secret is shown once (P6, C1)', function () {
    $admin = User::factory()->platformAdmin()->create();
    [$headers, $tokenId] = adminHeaders($admin, null);

    postJson('/api/v1/admin/second-factor/enrol', [], $headers)->assertStatus(409)->assertJsonPath('error.code', 'enrolment_closed');

    expect(runArtisan('user:second-factor', ['--email' => $admin->email, '--open' => true]))->toBe(0);
    expect(getJson('/api/v1/admin/second-factor', $headers)->json('data'))->toMatchArray(['enrolled' => false, 'enrolmentOpen' => true]);

    $enrol = postJson('/api/v1/admin/second-factor/enrol', [], $headers)->assertOk();
    $secret = jsonString($enrol, 'data.secret');
    expect($enrol->json('data.uri'))->toStartWith('otpauth://totp/Prodmee:')
        // Encrypted at rest (C1): the column does not hold the secret.
        ->and(DB::table('user_second_factors')->where('user_id', $admin->id)->value('secret_encrypted'))->not->toContain($secret);

    $confirm = postJson('/api/v1/admin/second-factor/confirm', ['code' => totpNow($secret)], $headers)->assertOk();
    $codes = jsonStrings($confirm, 'data.recoveryCodes');
    expect($codes)->toHaveCount(10)
        ->and(passedAt($tokenId))->not->toBeNull()
        ->and(AccountActivity::query()->where('user_id', $admin->id)->where('event', 'second_factor.enrolled')->count())->toBe(1)
        // Stored hashed (C1).
        ->and(RecoveryCode::query()->where('user_id', $admin->id)->pluck('code_hmac')->intersect($codes)->count())->toBe(0);

    // Never returned again: enrol and confirm are closed, and no response carries the secret.
    postJson('/api/v1/admin/second-factor/enrol', [], $headers)->assertStatus(409)->assertJsonPath('error.code', 'second_factor_enrolled');
    expect(getJson('/api/v1/admin/second-factor', $headers)->getContent())->not->toContain($secret)
        ->and(getJson('/api/v1/admin/second-factor', $headers)->json('data.enrolled'))->toBeTrue();
});

test('an expired enrolment window is closed', function () {
    $admin = User::factory()->platformAdmin()->create();
    expect(runArtisan('user:second-factor', ['--email' => $admin->email, '--open' => true]))->toBe(0);
    travel(25)->hours();
    [$headers] = adminHeaders($admin, null);

    postJson('/api/v1/admin/second-factor/enrol', [], $headers)->assertStatus(409)->assertJsonPath('error.code', 'enrolment_closed');
});

test('user:create --platform-admin opens enrolment; --dry-run writes nothing', function () {
    expect(runArtisan('user:create', ['--email' => 'ops@example.test', '--name' => 'Ops', '--platform-admin' => true, '--dry-run' => true]))->toBe(0);
    expect(User::query()->where('email', 'ops@example.test')->exists())->toBeFalse();

    expect(runArtisan('user:create', ['--email' => 'ops@example.test', '--name' => 'Ops', '--platform-admin' => true]))->toBe(0);
    $factor = secondFactorOf(User::query()->where('email', 'ops@example.test')->firstOrFail());
    expect($factor->enrolment_open_until?->isFuture())->toBeTrue()
        ->and($factor->confirmed_at)->toBeNull();
});

test('a pass is bound to the token that entered the code: another device of the same admin is still refused (P1)', function () {
    [$admin, $secret] = enrolledAdmin();
    [$first, $firstId] = adminHeaders($admin, null);
    [$second, $secondId] = adminHeaders($admin, null);

    postJson('/api/v1/admin/second-factor/verify', ['code' => totpNow($secret)], $first)->assertOk();
    expect(passedAt($firstId))->not->toBeNull()->and(passedAt($secondId))->toBeNull();

    app('auth')->forgetGuards();
    getJson('/api/v1/admin/activity', $first)->assertOk();
    app('auth')->forgetGuards();
    getJson('/api/v1/admin/activity', $second)->assertStatus(403)->assertJsonPath('error.code', 'second_factor_required');
});

test('a pass lasts 12 hours (P2)', function () {
    [$admin] = enrolledAdmin();
    [$fresh] = adminHeaders($admin, 11 * 60 + 59);
    getJson('/api/v1/admin/activity', $fresh)->assertOk();

    [$old] = adminHeaders($admin, 12 * 60 + 1);
    getJson('/api/v1/admin/activity', $old)->assertStatus(403)->assertJsonPath('error.code', 'second_factor_required');
});

test('a code is accepted once: replay is refused, even within its 30 seconds (C1)', function () {
    [$admin, $secret] = enrolledAdmin();
    [$headers] = adminHeaders($admin, null);
    $code = totpNow($secret);

    postJson('/api/v1/admin/second-factor/verify', ['code' => $code], $headers)->assertOk();
    app('auth')->forgetGuards();
    postJson('/api/v1/admin/second-factor/verify', ['code' => $code], $headers)->assertStatus(422)->assertJsonPath('error.code', 'second_factor_invalid');
});

test('replay is one SQL condition: a row whose last step is the current one refuses the current code (C1, changed under the code)', function () {
    [$admin, $secret] = enrolledAdmin();
    [$headers] = adminHeaders($admin, null);
    $step = Totp::step(now()->getTimestamp());
    DB::table('user_second_factors')->where('user_id', $admin->id)->update(['last_step' => $step]);

    postJson('/api/v1/admin/second-factor/verify', ['code' => totpNow($secret)], $headers)->assertStatus(422);
    // A code for the next step (within the tolerance) is still accepted.
    app('auth')->forgetGuards();
    postJson('/api/v1/admin/second-factor/verify', ['code' => totpNow($secret, 1)], $headers)->assertOk();
});

test('one step of tolerance each side, and no more', function () {
    [$admin, $secret] = enrolledAdmin();
    [$headers] = adminHeaders($admin, null);

    postJson('/api/v1/admin/second-factor/verify', ['code' => totpNow($secret, -2)], $headers)->assertStatus(422);
    app('auth')->forgetGuards();
    postJson('/api/v1/admin/second-factor/verify', ['code' => totpNow($secret, -1)], $headers)->assertOk();
});

test('five wrong codes lock the second factor for 15 minutes; a right code is refused while locked (C1)', function () {
    [$admin, $secret] = enrolledAdmin();
    [$headers] = adminHeaders($admin, null);

    foreach (range(1, 4) as $i) {
        app('auth')->forgetGuards();
        postJson('/api/v1/admin/second-factor/verify', ['code' => '000000'], $headers)->assertStatus(422);
    }
    expect(secondFactorOf($admin)->failed_attempts)->toBe(4)->and(secondFactorOf($admin)->locked_until)->toBeNull();
    app('auth')->forgetGuards();
    postJson('/api/v1/admin/second-factor/verify', ['code' => '000000'], $headers)->assertStatus(422);
    expect(secondFactorOf($admin)->locked_until?->isFuture())->toBeTrue()
        ->and(AccountActivity::query()->where('user_id', $admin->id)->where('event', 'second_factor.locked')->count())->toBe(1);

    app('auth')->forgetGuards();
    postJson('/api/v1/admin/second-factor/verify', ['code' => totpNow($secret)], $headers)
        ->assertStatus(429)->assertJsonPath('error.code', 'second_factor_locked')->assertHeader('Retry-After');

    // After 15 minutes the count starts again.
    travel(16)->minutes();
    app('auth')->forgetGuards();
    postJson('/api/v1/admin/second-factor/verify', ['code' => totpNow($secret)], $headers)->assertOk();
    expect(secondFactorOf($admin)->failed_attempts)->toBe(0);
});

test('the attempt limit is one SQL statement: a row already at four failures locks on the next wrong code (changed under the code)', function () {
    [$admin] = enrolledAdmin();
    [$headers] = adminHeaders($admin, null);
    DB::table('user_second_factors')->where('user_id', $admin->id)->update(['failed_attempts' => 4]);

    postJson('/api/v1/admin/second-factor/verify', ['code' => '000000'], $headers)->assertStatus(422);
    expect(secondFactorOf($admin)->locked_until?->isFuture())->toBeTrue();
});

test('the lockout is one SQL condition: a row locked in the database refuses a right code (changed under the code)', function () {
    [$admin, $secret] = enrolledAdmin();
    [$headers] = adminHeaders($admin, null);
    DB::table('user_second_factors')->where('user_id', $admin->id)->update(['locked_until' => now()->addMinutes(5)]);

    postJson('/api/v1/admin/second-factor/verify', ['code' => totpNow($secret)], $headers)->assertStatus(429);
    expect(secondFactorOf($admin)->failed_attempts)->toBe(0);
});

test('a recovery code works once, and counts as an attempt (C1, P7)', function () {
    $admin = User::factory()->platformAdmin()->create();
    expect(runArtisan('user:second-factor', ['--email' => $admin->email, '--open' => true]))->toBe(0);
    [$headers] = adminHeaders($admin, null);
    $secret = jsonString(postJson('/api/v1/admin/second-factor/enrol', [], $headers), 'data.secret');
    $codes = jsonStrings(postJson('/api/v1/admin/second-factor/confirm', ['code' => totpNow($secret)], $headers), 'data.recoveryCodes');

    [$device] = adminHeaders($admin, null);
    postJson('/api/v1/admin/second-factor/verify', ['recoveryCode' => strtoupper($codes[0])], $device)->assertOk();
    [$another] = adminHeaders($admin, null);
    postJson('/api/v1/admin/second-factor/verify', ['recoveryCode' => $codes[0]], $another)->assertStatus(422);
    expect(RecoveryCode::query()->where('user_id', $admin->id)->whereNotNull('used_at')->count())->toBe(1);
});

test('the reset command removes the factor, signs out everywhere and opens enrolment; --dry-run writes nothing (P7)', function () {
    [$admin] = enrolledAdmin();
    adminHeaders($admin);
    expect(runArtisan('user:second-factor', ['--email' => $admin->email, '--reset' => true, '--dry-run' => true]))->toBe(0);
    expect(secondFactorOf($admin)->confirmed_at)->not->toBeNull()->and($admin->tokens()->count())->toBe(1);

    expect(runArtisan('user:second-factor', ['--email' => $admin->email, '--reset' => true]))->toBe(0);
    $factor = secondFactorOf($admin);
    expect($factor->confirmed_at)->toBeNull()
        ->and($factor->secret_encrypted)->toBeNull()
        ->and($factor->enrolment_open_until?->isFuture())->toBeTrue()
        ->and($admin->tokens()->count())->toBe(0)
        ->and(PlatformActivity::query()->where('event', 'second_factor.reset')->count())->toBe(1);

    expect(runArtisan('user:second-factor', ['--email' => 'nobody@example.test', '--open' => true]))->toBe(1);
});

test('no secret, code or recovery code reaches the logs or the activity rows', function () {
    $admin = User::factory()->platformAdmin()->create();
    expect(runArtisan('user:second-factor', ['--email' => $admin->email, '--open' => true]))->toBe(0);
    [$headers] = adminHeaders($admin, null);
    $lines = [];
    Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$lines): void {
        $lines[] = $e->message.' '.json_encode($e->context);
    });
    $secret = jsonString(postJson('/api/v1/admin/second-factor/enrol', [], $headers), 'data.secret');
    $code = totpNow($secret);
    $codes = jsonStrings(postJson('/api/v1/admin/second-factor/confirm', ['code' => $code], $headers), 'data.recoveryCodes');
    app('auth')->forgetGuards();
    postJson('/api/v1/admin/second-factor/verify', ['code' => '123456'], $headers);

    $stored = AccountActivity::query()->where('user_id', $admin->id)->get()->toJson();
    foreach ([$secret, $code, ...$codes] as $value) {
        expect(str_contains(implode("\n", $lines), $value))->toBeFalse()
            ->and(str_contains($stored, $value))->toBeFalse();
    }
});
