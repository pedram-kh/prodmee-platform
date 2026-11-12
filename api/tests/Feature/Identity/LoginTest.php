<?php

use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Jobs\SendLoginCode;
use App\Domain\Identity\Mail\LoginCodeMail;
use App\Domain\Identity\Models\LoginCode;
use App\Domain\Identity\Models\User;
use App\Support\Security\Hmac;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\travel;
use function Pest\Laravel\withServerVariables;

/*
| POST /api/v1/auth/login (P1-01, D3/D7): one generic failure for every reason (T7).
*/

const GENERIC_FAILURE = '{"error":{"code":"invalid_code","message":"That code is not valid. Request a new one if needed."}}';

function issueCode(string $email): string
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

/**
 * @return TestResponse<Response>
 */
function login(string $email, string $code, string $ip = '10.1.0.1'): TestResponse
{
    return withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/auth/login', ['email' => $email, 'code' => $code]);
}

function wrongCode(string $right): string
{
    return $right === '000000' ? '000001' : '000000';
}

test('the right code returns a bearer token and the user', function () {
    $user = User::factory()->create(['email' => 'ana@example.test', 'name' => 'Ana']);
    $code = issueCode('ana@example.test');

    $response = login('ANA@example.test ', $code)->assertOk();

    $response->assertJsonPath('data.tokenType', 'Bearer')
        ->assertJsonPath('data.user.id', $user->id)
        ->assertJsonPath('data.user.email', 'ana@example.test')
        ->assertJsonPath('data.user.name', 'Ana')
        ->assertJsonPath('data.user.locale', 'en')
        ->assertJsonPath('data.user.platformRole', 'none');
    expect($response->json('data.token'))->toBeString()->toContain('|prodmee_')
        ->and($user->tokens()->count())->toBe(1);
});

test('the first login activates an invited user and sets email_verified_at', function () {
    $user = User::factory()->invited()->create(['email' => 'new@example.test']);

    login('new@example.test', issueCode('new@example.test'))->assertOk();

    $user->refresh();
    expect($user->status)->toBe(UserStatus::Active)
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->last_login_at)->not->toBeNull();
});

test('an expired code is rejected', function () {
    User::factory()->create(['email' => 'ana@example.test']);
    $code = issueCode('ana@example.test');

    travel(10)->minutes();
    travel(1)->seconds();

    expect(login('ana@example.test', $code)->assertStatus(422)->getContent())->toBe(GENERIC_FAILURE);
});

test('a used code cannot be used again', function () {
    User::factory()->create(['email' => 'ana@example.test']);
    $code = issueCode('ana@example.test');

    login('ana@example.test', $code)->assertOk();

    expect(login('ana@example.test', $code)->assertStatus(422)->getContent())->toBe(GENERIC_FAILURE);
});

test('a wrong code counts an attempt', function () {
    User::factory()->create(['email' => 'ana@example.test']);
    $code = issueCode('ana@example.test');

    login('ana@example.test', wrongCode($code))->assertStatus(422);

    expect(LoginCode::query()->sole()->attempts)->toBe(1);
});

test('the sixth attempt is rejected even with the right code', function () {
    User::factory()->create(['email' => 'ana@example.test']);
    $code = issueCode('ana@example.test');

    foreach (range(1, 5) as $i) {
        login('ana@example.test', wrongCode($code), "10.1.1.{$i}")->assertStatus(422);
    }

    expect(login('ana@example.test', $code, '10.1.1.6')->assertStatus(422)->getContent())->toBe(GENERIC_FAILURE);
});

test('the fifth attempt with the right code still works', function () {
    User::factory()->create(['email' => 'ana@example.test']);
    $code = issueCode('ana@example.test');

    foreach (range(1, 4) as $i) {
        login('ana@example.test', wrongCode($code), "10.1.2.{$i}")->assertStatus(422);
    }

    login('ana@example.test', $code, '10.1.2.5')->assertOk();
});

test('another user\'s code is rejected', function () {
    User::factory()->create(['email' => 'ana@example.test']);
    User::factory()->create(['email' => 'ben@example.test']);
    $anasCode = issueCode('ana@example.test');
    issueCode('ben@example.test');

    expect(login('ben@example.test', $anasCode)->assertStatus(422)->getContent())->toBe(GENERIC_FAILURE);
});

test('a disabled user cannot sign in with a code issued before being disabled', function () {
    $user = User::factory()->create(['email' => 'ana@example.test']);
    $code = issueCode('ana@example.test');
    $user->forceFill(['status' => UserStatus::Disabled])->save();

    expect(login('ana@example.test', $code)->assertStatus(422)->getContent())->toBe(GENERIC_FAILURE);
    expect($user->tokens()->count())->toBe(0);
});

test('an unknown email gets the same failure as a wrong code', function () {
    User::factory()->create(['email' => 'ana@example.test']);
    $code = issueCode('ana@example.test');

    $wrong = login('ana@example.test', wrongCode($code))->assertStatus(422)->getContent();
    $unknown = login('nobody@example.test', $code)->assertStatus(422)->getContent();

    expect($unknown)->toBe($wrong)->toBe(GENERIC_FAILURE);
});

test('the eleventh verify in a minute from one IP is rate limited', function () {
    foreach (range(1, 10) as $i) {
        login("p{$i}@example.test", '123456', '10.1.3.1')->assertStatus(422);
    }

    login('p11@example.test', '123456', '10.1.3.1')
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'rate_limited');
});

test('a code can be consumed only once even when two verifies race', function () {
    User::factory()->create(['email' => 'ana@example.test']);
    $code = issueCode('ana@example.test');
    $record = LoginCode::query()->sole();

    // The other request won the race between our read and our update.
    LoginCode::query()->whereKey($record->id)->update(['consumed_at' => now()]);
    $consumedAgain = LoginCode::query()->whereKey($record->id)->whereNull('consumed_at')->update(['consumed_at' => now()]);
    expect($consumedAgain)->toBe(0);

    // And the HTTP path agrees: nothing left to consume.
    login('ana@example.test', $code)->assertStatus(422);
    expect(User::query()->sole()->tokens()->count())->toBe(0);
});

test('login events are logged without the code or the raw email', function () {
    $logs = [];
    Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logs) {
        $logs[] = $e->message.' '.json_encode($e->context);
    });
    $user = User::factory()->create(['email' => 'ana@example.test']);
    $code = issueCode('ana@example.test');

    login('ana@example.test', wrongCode($code), '10.1.4.1');
    foreach (range(2, 5) as $i) {
        login('ana@example.test', wrongCode($code), "10.1.4.{$i}");
    }
    login('nobody@example.test', $code, '10.1.4.9');

    $all = implode("\n", $logs);
    foreach (['auth.code.requested', 'auth.login.failed', 'auth.login.locked', Hmac::email('ana@example.test'), Hmac::email('nobody@example.test')] as $expected) {
        expect(str_contains($all, $expected))->toBeTrue("missing in logs: $expected");
    }
    foreach (['ana@example.test', 'nobody@example.test', $code, hash('sha256', 'ana@example.test')] as $forbidden) {
        expect(str_contains($all, $forbidden))->toBeFalse("leaked into logs: $forbidden");
    }
});

test('a code with five attempts used is refused even with the right code, and the counter stays at five', function () {
    User::factory()->create(['email' => 'ana@example.test']);
    $code = issueCode('ana@example.test');
    LoginCode::query()->update(['attempts' => 5]);

    expect(login('ana@example.test', $code)->assertStatus(422)->getContent())->toBe(GENERIC_FAILURE);
    login('ana@example.test', $code, '10.1.5.2')->assertStatus(422);

    expect(LoginCode::query()->sole()->attempts)->toBe(5)
        ->and(User::query()->sole()->tokens()->count())->toBe(0);
});

test('the attempt limit is enforced by the database update, not by the value read earlier', function () {
    // P1-01 review F1: concurrent verifies must not all pass the limit check with a stale count.
    // Simulate another request using up the attempts between our read and our update: as soon as
    // AttemptLogin has loaded the code (attempts = 0), the database row is moved to 5.
    User::factory()->create(['email' => 'ana@example.test']);
    $code = issueCode('ana@example.test');

    LoginCode::retrieved(function (LoginCode $loaded) {
        DB::table('login_codes')->where('id', $loaded->id)->update(['attempts' => 5]);
    });

    expect(login('ana@example.test', $code)->assertStatus(422)->getContent())->toBe(GENERIC_FAILURE);
    expect(LoginCode::query()->sole()->attempts)->toBe(5)
        ->and(User::query()->sole()->tokens()->count())->toBe(0);
});
