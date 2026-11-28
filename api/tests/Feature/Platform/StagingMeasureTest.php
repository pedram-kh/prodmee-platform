<?php

use App\Domain\Identity\Models\PersonalAccessToken;
use App\Domain\Identity\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/*
| Staging S-03: `staging:measure` (TD-016, TD-037). Staging only; the token stays inside, is never
| printed and is deleted; numbers only.
*/

const MEASURE_ORIGIN = 'https://dmeasure.cloudfront.net';

test('it refuses unless APP_ENV is staging', function () {
    expect(Artisan::call('staging:measure', ['what' => 'tokens', '--origin' => MEASURE_ORIGIN]))->toBe(1)
        ->and(Artisan::output())->toContain('runs only when APP_ENV=staging');
});

test('tokens: N authenticated calls and the update counter, the token deleted and never printed', function () {
    app()->detectEnvironment(fn () => 'staging');
    User::factory()->create(['email' => 'olivia@example.test']);
    Http::fake(['*' => Http::response(['data' => []], 200)]);

    expect(Artisan::call('staging:measure', ['what' => 'tokens', '--origin' => MEASURE_ORIGIN, '--requests' => 5, '--settle' => 0]))->toBe(0);
    $output = Artisan::output();

    Http::assertSentCount(5);
    $bearer = '';
    Http::assertSent(function (Request $request) use (&$bearer): bool {
        $header = $request->header('Authorization')[0] ?? '';
        $bearer = is_string($header) ? substr($header, 7) : '';

        return $request->url() === MEASURE_ORIGIN.'/api/v1/me';
    });
    expect($output)->toContain('tokens: 5 calls to /api/v1/me')->toContain('n_tup_upd')
        ->and($output)->not->toContain($bearer)
        ->and(PersonalAccessToken::query()->count())->toBe(0);
});

test('streams: K at once and one long, ended cleanly or not, the token deleted', function (string $body, int $exit) {
    app()->detectEnvironment(fn () => 'staging');
    User::factory()->create(['email' => 'olivia@example.test']);
    Http::fake([
        MEASURE_ORIGIN.'/api/v1/me/sicala/conversations' => Http::response(['data' => ['id' => (string) Str::uuid7()]], 201),
        '*' => Http::response($body, 200, ['Content-Type' => 'text/event-stream']),
    ]);

    expect(Artisan::call('staging:measure', ['what' => 'streams', '--origin' => MEASURE_ORIGIN, '--concurrent' => 2]))->toBe($exit);
    $output = Artisan::output();

    expect($output)->toContain('streams: 2 at once')->toContain('streams: long reply')
        ->and(PersonalAccessToken::query()->count())->toBe(0);
})->with([
    'clean' => ["event: text.delta\ndata: {\"text\":\"Hi\"}\n\nevent: message.end\ndata: {\"status\":\"idle\"}\n\n", 0],
    'an error' => ["event: error\ndata: {\"code\":\"sicala_error\"}\n\nevent: message.end\ndata: {}\n\n", 1],
    'cut' => ["event: text.delta\ndata: {\"text\":\"Hi\"}\n\n", 1],
]);

test('what must be tokens or streams', function () {
    app()->detectEnvironment(fn () => 'staging');
    User::factory()->create(['email' => 'olivia@example.test']);

    expect(Artisan::call('staging:measure', ['what' => 'other', '--origin' => MEASURE_ORIGIN]))->toBe(1)
        ->and(PersonalAccessToken::query()->count())->toBe(0);
});
