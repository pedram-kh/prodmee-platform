<?php

use App\Domain\Content\Models\WriterProfile;
use App\Domain\Identity\Enums\PlatformRole;
use App\Domain\Identity\Jobs\SendSignupCode;
use App\Domain\Identity\Mail\SignupMail;
use App\Domain\Identity\Models\LoginCode;
use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\AccountActivity;
use App\Domain\Tenancy\Models\Membership;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\getJson;
use function Pest\Laravel\withServerVariables;

/*
| P4 run 1, Clearance Q3 and Pedram's change to P1: writer self sign-up, only while `signup.open` is
| on. No account before the code is verified; the same answer for a known and an unknown email;
| limits per IP and per email; a signed-up person is never a platform admin and never a member of a
| company. On staging the fixed code is accepted at the verify step under the same rules.
*/

const SIGNUP_FIXED_CODE = '480263';

beforeEach(function () {
    Feature::flushCache();

});

/** Requests a sign-up code; returns the emailed code ('' when the mail carried none). */
function signupIssue(string $email, string $ip = '10.7.0.1'): string
{
    Mail::fake();
    withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/auth/signup', ['email' => $email, 'locale' => 'es'])->assertStatus(202);
    $code = '';
    Mail::assertSent(SignupMail::class, function (SignupMail $mail) use (&$code) {
        $code = (string) $mail->code;

        return true;
    });

    return $code;
}

/** @return TestResponse<Response> */
function signupVerify(string $email, string $code, string $ip = '10.7.0.1', string $pen = 'La Pluma'): TestResponse
{
    app('auth')->forgetGuards();

    return withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/auth/signup/verify', ['email' => $email, 'code' => $code, 'name' => 'Lucía Ramos', 'penName' => $pen, 'locale' => 'es']);
}

test('off by default: both steps answer 404 and the sign-in options say so; nothing is queued', function () {
    Queue::fake();

    withServerVariables(['REMOTE_ADDR' => '10.7.0.9'])->postJson('/api/v1/auth/signup', ['email' => 'new@example.com'])->assertNotFound();
    signupVerify('new@example.com', '123456')->assertNotFound();
    expect(getJson('/api/v1/auth/options')->json('data.signup'))->toBeFalse();

    Queue::assertNothingPushed();
    expect(User::query()->count())->toBe(0);
});

test('Q3: the request answers the same for an unknown, a known and a disabled email, and creates no account', function () {
    signupOn();
    Queue::fake();
    User::factory()->create(['email' => 'known@example.com']);
    User::factory()->create(['email' => 'gone@example.com', 'status' => 'disabled']);

    $bodies = [];
    foreach (['new@example.com', 'known@example.com', 'gone@example.com'] as $i => $email) {
        $r = withServerVariables(['REMOTE_ADDR' => '10.7.1.'.$i])->postJson('/api/v1/auth/signup', ['email' => $email])->assertStatus(202);
        $bodies[] = $r->getContent();
    }

    expect(array_unique($bodies))->toHaveCount(1)
        ->and(User::query()->count())->toBe(2)
        ->and(getJson('/api/v1/auth/options')->json('data.signup'))->toBeTrue();
    Queue::assertPushed(SendSignupCode::class, 3);
});

test('Q3: an unknown email gets a code; a known one a mail with none; a disabled one nothing', function () {
    signupOn();
    User::factory()->create(['email' => 'known@example.com']);
    User::factory()->create(['email' => 'gone@example.com', 'status' => 'disabled']);

    expect(signupIssue('new@example.com'))->toMatch('/^\d{6}$/')
        ->and(LoginCode::query()->where('email', 'new@example.com')->count())->toBe(1);

    expect(signupIssue('known@example.com'))->toBe('')
        ->and(LoginCode::query()->where('email', 'known@example.com')->count())->toBe(0);

    Mail::fake();
    withServerVariables(['REMOTE_ADDR' => '10.7.0.3'])->postJson('/api/v1/auth/signup', ['email' => 'gone@example.com'])->assertStatus(202);
    Mail::assertNothingSent();
});

test('Q3: no account exists before the code is verified; then one account, its writer persona and a token', function () {
    signupOn();
    $code = signupIssue('Lucia@Example.com');

    expect(User::query()->count())->toBe(0)
        ->and(WriterProfile::query()->count())->toBe(0);

    $r = signupVerify('lucia@example.com', $code)->assertCreated();

    $user = User::query()->sole();
    expect($user->email)->toBe('lucia@example.com')
        ->and($user->name)->toBe('Lucía Ramos')
        ->and($user->locale->value)->toBe('es')
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($r->json('data.tokenType'))->toBe('Bearer')
        ->and($r->json('data.user.writer.penName'))->toBe('La Pluma')
        ->and(WriterProfile::query()->where('user_id', $user->id)->value('pen_name'))->toBe('La Pluma')
        ->and(AccountActivity::query()->where('user_id', $user->id)->pluck('event')->all())->toContain('auth.signed_up', 'writer.created');

    // The token works: the writer's own routes answer.
    app('auth')->forgetGuards();
    getJson('/api/v1/me/writer', ['Authorization' => 'Bearer '.jsonString($r, 'data.token')])->assertOk()->assertJsonPath('data.penName', 'La Pluma');
});

test('Q3: a signed-up person is never a platform admin and never a member of any company', function () {
    signupOn();
    makeCompany(['name' => 'Acme']);
    $code = signupIssue('lucia@example.com');
    // Extra fields are ignored, never applied.
    app('auth')->forgetGuards();
    withServerVariables(['REMOTE_ADDR' => '10.7.0.1'])->postJson('/api/v1/auth/signup/verify', [
        'email' => 'lucia@example.com', 'code' => $code, 'name' => 'L', 'penName' => 'P',
        'platformRole' => 'admin', 'platform_role' => 'admin', 'companyId' => 'x', 'role' => 'owner',
    ])->assertCreated();

    $user = User::query()->sole();
    expect($user->platform_role)->toBe(PlatformRole::None)
        ->and(Membership::query()->withoutGlobalScopes()->where('user_id', $user->id)->count())->toBe(0);
});

test('Q3: without a requested code, with a wrong code, or for an email that has an account, the same 422 and no account', function () {
    signupOn();
    User::factory()->create(['email' => 'known@example.com']);

    $none = signupVerify('nobody@example.com', '123456')->assertStatus(422);
    $code = signupIssue('new@example.com');
    $wrong = signupVerify('new@example.com', $code === '000000' ? '000001' : '000000')->assertStatus(422);
    $known = signupVerify('known@example.com', '123456')->assertStatus(422);

    expect($none->json('error.code'))->toBe('invalid_code')
        ->and($wrong->json('error.code'))->toBe('invalid_code')
        ->and($known->json('error.code'))->toBe('invalid_code')
        ->and(User::query()->where('email', '!=', 'known@example.com')->count())->toBe(0);
});

test('Q3: a code is single use and locks after five wrong attempts, like a sign-in code', function () {
    signupOn();
    $code = signupIssue('new@example.com');
    $wrong = $code === '000000' ? '000001' : '000000';
    foreach (range(1, 5) as $i) {
        signupVerify('new@example.com', $wrong, '10.7.2.'.$i)->assertStatus(422);
    }
    // Locked: the right code no longer works.
    signupVerify('new@example.com', $code, '10.7.2.9')->assertStatus(422);
    expect(User::query()->count())->toBe(0);

    $again = signupIssue('other@example.com', '10.7.3.1');
    signupVerify('other@example.com', $again, '10.7.3.1')->assertCreated();
    signupVerify('other@example.com', $again, '10.7.3.2', 'Second')->assertStatus(422);
    expect(User::query()->count())->toBe(1)->and(WriterProfile::query()->count())->toBe(1);
});

test('Q3: limits per IP address and per email at the request step', function () {
    signupOn();
    Queue::fake();

    // Per email: 3 in 10 minutes, whatever the address.
    foreach (range(1, 3) as $i) {
        withServerVariables(['REMOTE_ADDR' => '10.8.0.'.$i])->postJson('/api/v1/auth/signup', ['email' => 'same@example.com'])->assertStatus(202);
    }
    withServerVariables(['REMOTE_ADDR' => '10.8.0.9'])->postJson('/api/v1/auth/signup', ['email' => 'Same@Example.com'])->assertStatus(429);

    // Per IP: 6 a minute, whatever the email.
    foreach (range(1, 6) as $i) {
        withServerVariables(['REMOTE_ADDR' => '10.8.1.1'])->postJson('/api/v1/auth/signup', ['email' => "p{$i}@example.com"])->assertStatus(202);
    }
    withServerVariables(['REMOTE_ADDR' => '10.8.1.1'])->postJson('/api/v1/auth/signup', ['email' => 'p7@example.com'])->assertStatus(429);
});

test('Q3: limits per IP address and per email at the verify step', function () {
    signupOn();

    foreach (range(1, 10) as $i) {
        signupVerify('same@example.com', '123456', '10.9.0.'.$i)->assertStatus(422);
    }
    signupVerify('same@example.com', '123456', '10.9.0.99')->assertStatus(429);

    foreach (range(1, 10) as $i) {
        signupVerify("p{$i}@example.com", '123456', '10.9.1.1')->assertStatus(422);
    }
    signupVerify('p11@example.com', '123456', '10.9.1.1')->assertStatus(429);
});

test('P1 change: on staging the fixed code works at sign-up once a code was requested, recorded fixed_code', function () {
    signupOn();
    config()->set('prodmee.auth.fixed_code', SIGNUP_FIXED_CODE);

    // Not without a requested code.
    signupVerify('new@example.com', SIGNUP_FIXED_CODE)->assertStatus(422);
    expect(User::query()->count())->toBe(0);

    signupIssue('new@example.com');
    signupVerify('new@example.com', SIGNUP_FIXED_CODE)->assertCreated();

    $user = User::query()->sole();
    expect(AccountActivity::query()->where('user_id', $user->id)->where('event', 'auth.signed_up')->value('properties'))->toMatchArray(['method' => 'fixed_code']);
});

test('P1 change: the fixed code at sign-up counts attempts and locks like any code', function () {
    signupOn();
    config()->set('prodmee.auth.fixed_code', SIGNUP_FIXED_CODE);
    $code = signupIssue('new@example.com');
    $wrong = in_array('000000', [$code, SIGNUP_FIXED_CODE], true) ? '000001' : '000000';
    foreach (range(1, 5) as $i) {
        signupVerify('new@example.com', $wrong, '10.7.4.'.$i)->assertStatus(422);
    }
    signupVerify('new@example.com', SIGNUP_FIXED_CODE, '10.7.4.9')->assertStatus(422);
    expect(User::query()->count())->toBe(0);
});

test('P1 change: the fixed code never makes an account for an email that has one', function () {
    signupOn();
    config()->set('prodmee.auth.fixed_code', SIGNUP_FIXED_CODE);
    User::factory()->create(['email' => 'known@example.com']);
    signupIssue('known@example.com');

    signupVerify('known@example.com', SIGNUP_FIXED_CODE)->assertStatus(422);
    expect(WriterProfile::query()->count())->toBe(0);
});

test('the deploy step: feature:set signup.open on (dry run changes nothing), then off again', function () {
    expect(runArtisan('feature:set', ['flag' => 'signup.open', 'state' => 'on', '--dry-run' => true]))->toBe(0);
    Feature::flushCache();
    expect(getJson('/api/v1/auth/options')->json('data.signup'))->toBeFalse();

    expect(runArtisan('feature:set', ['flag' => 'signup.open', 'state' => 'on']))->toBe(0);
    Feature::flushCache();
    expect(getJson('/api/v1/auth/options')->json('data.signup'))->toBeTrue();

    expect(runArtisan('feature:set', ['flag' => 'signup.open', 'state' => 'off']))->toBe(0);
    Feature::flushCache();
    expect(getJson('/api/v1/auth/options')->json('data.signup'))->toBeFalse();
});
