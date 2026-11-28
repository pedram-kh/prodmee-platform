<?php

use App\Domain\Identity\Models\PersonalAccessToken;
use App\Domain\Identity\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

/*
| Staging S-02, C1: `staging:smoke-auth`. Staging only; an authenticated call with Authorization (and
| X-Company) through the origin; 200 and never a cache hit; the token never printed and deleted after.
*/

const SMOKE_ORIGIN = 'https://dexample.cloudfront.net';

function smokeStaging(): void
{
    app()->detectEnvironment(fn () => 'staging');
}

test('it refuses unless APP_ENV is staging', function () {
    expect(Artisan::call('staging:smoke-auth', ['--origin' => SMOKE_ORIGIN]))->toBe(1)
        ->and(Artisan::output())->toContain('runs only when APP_ENV=staging');
});

test('before the seed exists it says SKIP and passes', function () {
    smokeStaging();
    Http::fake();

    expect(Artisan::call('staging:smoke-auth', ['--origin' => SMOKE_ORIGIN]))->toBe(0)
        ->and(Artisan::output())->toContain('SKIP');
    Http::assertNothingSent();
});

test('a 200 that is not a cache hit passes; the token goes in Authorization, is never printed, and is deleted', function () {
    smokeStaging();
    User::factory()->create(['email' => 'olivia@example.test']);
    Http::fake(['*' => Http::response(['data' => []], 200, ['X-Cache' => 'Miss from cloudfront'])]);

    expect(Artisan::call('staging:smoke-auth', ['--origin' => SMOKE_ORIGIN]))->toBe(0);
    $output = Artisan::output();

    $sent = [];
    Http::assertSent(function (Request $request) use (&$sent): bool {
        $header = $request->header('Authorization')[0] ?? '';
        $header = is_string($header) ? $header : '';
        $sent[] = $header;

        return str_starts_with($request->url(), SMOKE_ORIGIN.'/api/v1/') && str_starts_with($header, 'Bearer ');
    });
    Http::assertSentCount(4);
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/api/v1/projects') && $request->hasHeader('X-Company'));
    foreach ($sent as $header) {
        expect($output)->not->toContain(substr($header, 7));
    }
    expect($output)->toContain('PASS /api/v1/me attempt 2: 200, X-Cache: Miss from cloudfront')
        ->and(PersonalAccessToken::query()->count())->toBe(0);
});

test('a cache hit, or an answer other than 200, fails', function (int $status, string $cache) {
    smokeStaging();
    User::factory()->create(['email' => 'olivia@example.test']);
    Http::fake(['*' => Http::response(['data' => []], $status, ['X-Cache' => $cache])]);

    expect(Artisan::call('staging:smoke-auth', ['--origin' => SMOKE_ORIGIN]))->toBe(1)
        ->and(Artisan::output())->toContain('FAIL')
        ->and(PersonalAccessToken::query()->count())->toBe(0);
})->with([[200, 'Hit from cloudfront'], [401, 'Miss from cloudfront'], [403, 'Error from cloudfront']]);

test('--origin must be an https address', function () {
    smokeStaging();

    expect(Artisan::call('staging:smoke-auth', ['--origin' => 'http://evil.example']))->toBe(1);
});
