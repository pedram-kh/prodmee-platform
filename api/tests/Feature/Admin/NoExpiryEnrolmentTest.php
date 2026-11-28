<?php

use App\Domain\Identity\Models\SecondFactor;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\SecondFactors;
use App\Domain\Platform\Models\AccountActivity;
use App\Domain\Platform\Models\PlatformActivity;
use Illuminate\Support\Facades\Artisan;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;

/*
| Staging S-03, R8b: an operator may open a platform admin's enrolment with no expiry (--no-expiry) on
| staging; production refuses it and keeps the 24-hour window; the window closes for good at setup;
| every opening is recorded.
*/

function enrolmentOf(string $email): ?SecondFactor
{
    $userId = User::query()->where('email', $email)->value('id');

    return is_string($userId) ? SecondFactor::query()->where('user_id', $userId)->first() : null;
}

test('user:create --platform-admin --no-expiry opens enrolment with no expiry, recorded', function () {
    app()->detectEnvironment(fn () => 'staging');

    expect(Artisan::call('user:create', ['--email' => 'root@example.test', '--name' => 'Root', '--platform-admin' => true, '--no-expiry' => true]))->toBe(0)
        ->and(Artisan::output())->toContain('no expiry');
    $factor = enrolmentOf('root@example.test');
    expect(SecondFactors::isNoExpiry($factor?->enrolment_open_until))->toBeTrue();

    $user = User::query()->where('email', 'root@example.test')->sole();
    expect(AccountActivity::query()->where('user_id', $user->id)->where('event', 'second_factor.enrolment_opened')->sole()->properties)->toBe(['expiry' => 'none'])
        ->and(PlatformActivity::query()->where('event', 'second_factor.enrolment_opened')->where('subject_id', $user->id)->sole()->properties)->toBe(['expiry' => 'none']);

    // Still open a year later (after the admin's first sign-in made the account active).
    $user->forceFill(['status' => 'active'])->save();
    travel(400)->days();
    [$headers] = adminHeaders($user, null);
    expect(getJson('/api/v1/admin/second-factor', $headers)->json('data.enrolmentOpen'))->toBeTrue();
});

test('user:second-factor --open --no-expiry opens it with no expiry', function () {
    app()->detectEnvironment(fn () => 'staging');
    $admin = User::factory()->platformAdmin()->create(['email' => 'ops@example.test']);

    expect(Artisan::call('user:second-factor', ['--email' => 'ops@example.test', '--open' => true, '--no-expiry' => true]))->toBe(0);

    expect(SecondFactors::isNoExpiry(enrolmentOf('ops@example.test')?->enrolment_open_until))->toBeTrue()
        ->and(PlatformActivity::query()->where('event', 'second_factor.enrolment_opened')->where('subject_id', $admin->id)->sole()->properties)->toBe(['expiry' => 'none']);
});

test('production refuses --no-expiry in both commands and in the service, and writes nothing', function () {
    app()->detectEnvironment(fn () => 'production');
    $admin = User::factory()->platformAdmin()->create(['email' => 'ops@example.test']);

    expect(Artisan::call('user:create', ['--email' => 'root@example.test', '--name' => 'Root', '--platform-admin' => true, '--no-expiry' => true]))->toBe(1)
        ->and(Artisan::output())->toContain('refused in production')
        ->and(User::query()->where('email', 'root@example.test')->exists())->toBeFalse();
    expect(Artisan::call('user:second-factor', ['--email' => 'ops@example.test', '--open' => true, '--no-expiry' => true]))->toBe(1)
        ->and(enrolmentOf('ops@example.test'))->toBeNull();
    expect(fn () => app(SecondFactors::class)->openEnrolment($admin, true))->toThrow(RuntimeException::class, 'refused in production')
        ->and(enrolmentOf('ops@example.test'))->toBeNull()
        ->and(PlatformActivity::query()->where('event', 'second_factor.enrolment_opened')->count())->toBe(0);
});

test('without --no-expiry the window is 24 hours, as before, and recorded as hours', function () {
    app()->detectEnvironment(fn () => 'staging');

    Artisan::call('user:create', ['--email' => 'root@example.test', '--name' => 'Root', '--platform-admin' => true]);

    $until = enrolmentOf('root@example.test')?->enrolment_open_until;
    expect($until?->between(now()->addHours(23)->addMinutes(59), now()->addHours(24)->addMinute()))->toBeTrue()
        ->and(SecondFactors::isNoExpiry($until))->toBeFalse()
        ->and(PlatformActivity::query()->where('event', 'second_factor.enrolment_opened')->sole()->properties)->toBe(['expiry' => 'hours']);
});

test('--no-expiry needs --platform-admin, or --open', function () {
    app()->detectEnvironment(fn () => 'staging');
    User::factory()->platformAdmin()->create(['email' => 'ops@example.test']);

    expect(Artisan::call('user:create', ['--email' => 'x@example.test', '--name' => 'X', '--no-expiry' => true]))->toBe(1)
        ->and(Artisan::call('user:second-factor', ['--email' => 'ops@example.test', '--reset' => true, '--no-expiry' => true]))->toBe(1);
});

test('a no-expiry enrolment closes for good once the authenticator is set up', function () {
    app()->detectEnvironment(fn () => 'staging');
    Artisan::call('user:create', ['--email' => 'root@example.test', '--name' => 'Root', '--platform-admin' => true, '--no-expiry' => true]);
    $user = User::query()->where('email', 'root@example.test')->sole();
    $user->forceFill(['status' => 'active'])->save();
    [$headers] = adminHeaders($user, null);

    $secret = jsonString(postJson('/api/v1/admin/second-factor/enrol', [], $headers)->assertOk(), 'data.secret');
    postJson('/api/v1/admin/second-factor/confirm', ['code' => totpNow($secret)], $headers)->assertOk();

    expect(enrolmentOf('root@example.test')?->enrolment_open_until)->toBeNull();
    postJson('/api/v1/admin/second-factor/enrol', [], $headers)->assertStatus(409)->assertJsonPath('error.code', 'second_factor_enrolled');
    expect(Artisan::call('user:second-factor', ['--email' => 'root@example.test', '--open' => true, '--no-expiry' => true]))->toBe(1);
});
