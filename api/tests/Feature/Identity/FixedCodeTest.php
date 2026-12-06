<?php

use App\Domain\Identity\Jobs\SendLoginCode;
use App\Domain\Identity\Mail\LoginCodeMail;
use App\Domain\Identity\Models\LoginCode;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\FixedCode;
use App\Domain\Identity\Services\Totp;
use App\Domain\Platform\Models\AccountActivity;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Process;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;
use function Pest\Laravel\withServerVariables;

/*
| CH-005 (ruling R4): the staging fixed sign-in code. Off unless set (a); never boots in production
| or with a weak value (a, c); never printed or logged (b); a platform admin at the first step only,
| never at the console's second factor (d, as ruled by R6); the same
| live code, attempts, lockout and rate limit as an emailed code, and recorded as a fixed-code
| sign-in (e). Every test uses its own throwaway value, never the one Pedram chooses.
*/

const FIXED_TEST_CODE = '370591';

/** Requests a code for the email; returns the emailed one (never equal to the test's fixed code). */
function fixedIssue(string $email): string
{
    do {
        Mail::fake();
        SendLoginCode::dispatch($email);
        $code = '';
        Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $mail) use (&$code) {
            $code = $mail->code;

            return true;
        });
    } while ($code === FIXED_TEST_CODE);

    return $code;
}

/** @return TestResponse<Response> */
function fixedLogin(string $email, string $code, string $ip = '10.5.0.1'): TestResponse
{
    return withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/auth/login', ['email' => $email, 'code' => $code]);
}

function fixedOn(string $value = FIXED_TEST_CODE): void
{
    config()->set('prodmee.auth.fixed_code', $value);
}

/** A wrong code that is not the emailed one (the candidates are never the fixed one). */
function fixedWrong(string $emailed): string
{
    return $emailed === '000000' ? '000001' : '000000';
}

/**
 * A real `php artisan` process with the empty environment file (never api/.env).
 *
 * @param  array<string, string>  $env
 */
function fixedBoot(array $env): ProcessResult
{
    return Process::path(base_path())
        ->env(['PRODMEE_ENVIRONMENT_FILE' => 'tests/environment.empty', 'COLUMNS' => '1000', ...$env])
        ->timeout(60)
        ->run(['php', 'artisan', '--version', '--no-interaction']);
}

function fixedSaid(ProcessResult $result): string
{
    return (string) preg_replace('/\s+/', ' ', $result->output().' '.$result->errorOutput());
}

// --- (a) off by default --------------------------------------------------------------------------

test('(a) off by default: the config holds no value and the fixed code is an ordinary wrong code', function () {
    expect(config('prodmee.auth.fixed_code'))->toBeNull()
        ->and(app(FixedCode::class)->enabled())->toBeFalse();
    User::factory()->create(['email' => 'ana@example.test']);
    fixedIssue('ana@example.test');

    fixedLogin('ana@example.test', FIXED_TEST_CODE)->assertStatus(422)->assertJsonPath('error.code', 'invalid_code');
    expect(LoginCode::query()->where('email', 'ana@example.test')->value('attempts'))->toBe(1);
});

test('(a) an empty AUTH_FIXED_CODE is off', function () {
    fixedOn('');
    User::factory()->create(['email' => 'ana@example.test']);
    fixedIssue('ana@example.test');

    expect(app(FixedCode::class)->enabled())->toBeFalse();
    fixedLogin('ana@example.test', FIXED_TEST_CODE)->assertStatus(422);
});

test('(a) the application refuses to start when the fixed code is set while the environment is production', function () {
    $refused = fixedBoot(['APP_ENV' => 'production', 'AUTH_FIXED_CODE' => FIXED_TEST_CODE]);
    expect($refused->exitCode())->not->toBe(0)
        ->and(fixedSaid($refused))->toContain('Refusing to boot: AUTH_FIXED_CODE is set while APP_ENV is production')
        // (b) never printed, not even in the refusal.
        ->and(fixedSaid($refused))->not->toContain(FIXED_TEST_CODE);

    // Every way but one: the same value boots on staging, and production boots without it.
    expect(fixedBoot(['APP_ENV' => 'staging', 'AUTH_FIXED_CODE' => FIXED_TEST_CODE])->exitCode())->toBe(0)
        ->and(fixedBoot(['APP_ENV' => 'production', 'AUTH_FIXED_CODE' => ''])->exitCode())->toBe(0);
});

test('(a) the boot check refuses production for any value, valid or not', function (string $value) {
    fixedOn($value);
    expect(fn () => FixedCode::assertBootable('production', config()))->toThrow(RuntimeException::class, 'APP_ENV is production');
})->with([FIXED_TEST_CODE, '111111', 'abc']);

// --- (c) the same format as a real code, and not weak ---------------------------------------------

test('(c) the application refuses to start with a weak value', function () {
    $refused = fixedBoot(['APP_ENV' => 'staging', 'AUTH_FIXED_CODE' => '234567']);

    expect($refused->exitCode())->not->toBe(0)
        ->and(fixedSaid($refused))->toContain('Refusing to boot: AUTH_FIXED_CODE is too simple')
        ->and(fixedSaid($refused))->not->toContain('234567');
});

test('(c) weak values are refused: one digit repeated, or a run up or down', function (string $value) {
    fixedOn($value);
    expect(FixedCode::weak($value))->toBeTrue()
        ->and(fn () => FixedCode::assertBootable('staging', config()))->toThrow(RuntimeException::class, 'too simple');
})->with(['000000', '111111', '999999', '123456', '234567', '012345', '654321', '987654', '890123', '210987']);

test('(c) a value that is not six digits is refused', function (string $value) {
    fixedOn($value);
    expect(fn () => FixedCode::assertBootable('staging', config()))->toThrow(RuntimeException::class, 'six digits');
})->with(['37059', '3705912', '37 059', 'abcdef', '37059a']);

test('(c) ordinary six-digit values boot', function (string $value) {
    fixedOn($value);
    expect(FixedCode::weak($value))->toBeFalse();
    FixedCode::assertBootable('staging', config());
    FixedCode::assertBootable('local', config());
})->with([FIXED_TEST_CODE, '112233', '135790', '121212', '100000']);

// --- the sign-in, (e) the same code, attempts, lockout and rate limit -----------------------------

test('(e) with the setting on, the fixed code signs in after a code is requested, and is recorded as a fixed-code sign-in', function () {
    fixedOn();
    $user = User::factory()->create(['email' => 'ana@example.test']);
    fixedIssue('ana@example.test');
    $logs = [];
    Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logs) {
        $logs[] = $e->message.' '.json_encode($e->context);
    });

    $response = fixedLogin('ANA@example.test', FIXED_TEST_CODE)->assertOk()->assertJsonPath('data.user.id', $user->id);

    $row = AccountActivity::query()->where('user_id', $user->id)->where('event', 'auth.signed_in')->sole();
    expect($row->properties)->toMatchArray(['method' => 'fixed_code'])
        ->and($row->properties['token_id'] ?? null)->toBeString()
        // The live code is used up, as by an emailed code.
        ->and(LoginCode::query()->where('email', 'ana@example.test')->whereNull('consumed_at')->exists())->toBeFalse()
        // (b) the value is never in the answer or a log line.
        ->and((string) $response->getContent())->not->toContain(FIXED_TEST_CODE);
    $logged = implode("\n", $logs);
    expect($logged)->toContain('auth.login.succeeded')->toContain('"method":"fixed_code"')
        ->and(str_contains($logged, FIXED_TEST_CODE))->toBeFalse();
});

test('(e) an emailed-code sign-in is recorded without the method, as before', function () {
    fixedOn();
    $user = User::factory()->create(['email' => 'ana@example.test']);

    fixedLogin('ana@example.test', fixedIssue('ana@example.test'))->assertOk();

    expect(AccountActivity::query()->where('user_id', $user->id)->where('event', 'auth.signed_in')->sole()->properties)->not->toHaveKey('method');
});

test('(e) the fixed code needs a live code: without a request, after it expired, or once it was used, it is refused', function () {
    fixedOn();
    User::factory()->create(['email' => 'ana@example.test']);

    fixedLogin('ana@example.test', FIXED_TEST_CODE)->assertStatus(422)->assertJsonPath('error.code', 'invalid_code');

    fixedIssue('ana@example.test');
    travel(11)->minutes();
    fixedLogin('ana@example.test', FIXED_TEST_CODE)->assertStatus(422);
    travel(-11)->minutes();

    fixedIssue('ana@example.test');
    fixedLogin('ana@example.test', FIXED_TEST_CODE)->assertOk();
    fixedLogin('ana@example.test', FIXED_TEST_CODE)->assertStatus(422);
});

test('(e) the fixed code counts an attempt, and after five wrong codes it is locked out like the emailed code', function () {
    fixedOn();
    $user = User::factory()->create(['email' => 'ana@example.test']);
    $emailed = fixedIssue('ana@example.test');
    $wrong = fixedWrong($emailed);

    foreach (range(1, 5) as $i) {
        fixedLogin('ana@example.test', $wrong, "10.5.1.$i")->assertStatus(422);
    }
    fixedLogin('ana@example.test', FIXED_TEST_CODE, '10.5.1.9')->assertStatus(422)->assertJsonPath('error.code', 'invalid_code');
    // The emailed code is locked out the same way.
    fixedLogin('ana@example.test', $emailed, '10.5.1.10')->assertStatus(422);
    expect($user->tokens()->count())->toBe(0)
        ->and(AccountActivity::query()->where('user_id', $user->id)->where('event', 'auth.locked')->count())->toBe(1);

    // Every way but one: four wrong codes leave the fifth attempt, and the fixed code uses it.
    $emailed = fixedIssue('ana@example.test');
    foreach (range(1, 4) as $i) {
        fixedLogin('ana@example.test', fixedWrong($emailed), "10.5.2.$i")->assertStatus(422);
    }
    fixedLogin('ana@example.test', FIXED_TEST_CODE, '10.5.2.9')->assertOk();
});

test('(e) the sign-in rate limit applies to the fixed code: the eleventh attempt in a minute from one address is refused', function () {
    fixedOn();
    User::factory()->create(['email' => 'ana@example.test']);
    $emailed = fixedIssue('ana@example.test');

    foreach (range(1, 10) as $i) {
        // Fresh codes so the lockout is not what stops it.
        if ($i % 4 === 0) {
            $emailed = fixedIssue('ana@example.test');
        }
        fixedLogin('ana@example.test', fixedWrong($emailed), '10.5.3.1')->assertStatus(422);
    }
    fixedIssue('ana@example.test');
    fixedLogin('ana@example.test', FIXED_TEST_CODE, '10.5.3.1')->assertStatus(429);
    fixedLogin('ana@example.test', FIXED_TEST_CODE, '10.5.3.2')->assertOk();
});

test('(e) a disabled account is refused with the fixed code', function () {
    fixedOn();
    User::factory()->create(['email' => 'off@example.test']);
    fixedIssue('off@example.test');
    User::query()->where('email', 'off@example.test')->update(['status' => 'disabled']);

    fixedLogin('off@example.test', FIXED_TEST_CODE)->assertStatus(422);
});

// --- (d), R6: platform admins at the first step only ----------------------------------------------

test('(d, R6) a platform admin signs in with the fixed code at the first step, and the console still asks for the authenticator', function () {
    fixedOn();
    [$admin, $secret] = enrolledAdmin(['email' => 'root@example.test']);
    fixedIssue('root@example.test');

    $token = jsonString(fixedLogin('root@example.test', FIXED_TEST_CODE)->assertOk(), 'data.token');
    // R6c: recorded as a fixed-code sign-in, like anyone's.
    expect(AccountActivity::query()->where('user_id', $admin->id)->where('event', 'auth.signed_in')->sole()->properties)
        ->toMatchArray(['method' => 'fixed_code']);

    app('auth')->forgetGuards();
    $headers = ['Authorization' => 'Bearer '.$token];
    // The console is closed until the second factor passes on this token.
    getJson('/api/v1/admin/activity', $headers)->assertStatus(403);
    // R6a: the fixed code is refused there (unless the authenticator happens to show the same digits).
    if (! in_array(FIXED_TEST_CODE, [totpNow($secret, -1), totpNow($secret), totpNow($secret, 1)], true)) {
        postJson('/api/v1/admin/second-factor/verify', ['code' => FIXED_TEST_CODE], $headers)->assertStatus(422)->assertJsonPath('error.code', 'second_factor_invalid');
        getJson('/api/v1/admin/activity', $headers)->assertStatus(403);
    }
    postJson('/api/v1/admin/second-factor/verify', ['code' => totpNow($secret)], $headers)->assertOk();
    getJson('/api/v1/admin/activity', $headers)->assertOk();
});

test('(d) the admin console\'s second factor refuses the fixed code', function () {
    [$admin, $secret] = enrolledAdmin();
    // A fixed value that is not the authenticator's code now or one step either side.
    $value = collect(['370591', '481602', '592713'])->first(fn (string $v) => ! in_array($v, [totpNow($secret, -1), totpNow($secret), totpNow($secret, 1)], true));
    expect($value)->toBeString();
    fixedOn((string) $value);
    [$headers] = adminHeaders($admin, null);

    postJson('/api/v1/admin/second-factor/verify', ['code' => $value], $headers)->assertStatus(422)->assertJsonPath('error.code', 'second_factor_invalid');
    getJson('/api/v1/admin/activity', $headers)->assertStatus(403);
    // The authenticator's code still passes.
    postJson('/api/v1/admin/second-factor/verify', ['code' => Totp::codeAt($secret, Totp::step(now()->getTimestamp()))], $headers)->assertOk();
});

// --- (g) the sign-in page's options ----------------------------------------------------------------

test('(g) the sign-in options say whether the fixed code is on, never its value', function () {
    getJson('/api/v1/auth/options')->assertOk()->assertExactJson(['data' => ['fixedCode' => false, 'signup' => false]]);

    fixedOn();
    $response = getJson('/api/v1/auth/options')->assertOk()->assertExactJson(['data' => ['fixedCode' => true, 'signup' => false]]);
    expect((string) $response->getContent())->not->toContain(FIXED_TEST_CODE);
});
