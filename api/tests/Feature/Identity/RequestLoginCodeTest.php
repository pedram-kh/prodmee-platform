<?php

use App\Domain\Identity\Jobs\SendLoginCode;
use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;
use function Pest\Laravel\withServerVariables;

/*
| POST /api/v1/auth/login-code (P1-01, D4/D6): the same answer, the same work, for every email.
*/

/**
 * @return TestResponse<Response>
 */
function requestCodeFor(string $email, string $ip = '10.0.0.1'): TestResponse
{
    return withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/auth/login-code', ['email' => $email]);
}

beforeEach(function () {
    User::factory()->create(['email' => 'known@example.test']);
    User::factory()->disabled()->create(['email' => 'disabled@example.test']);
});

test('requesting a code answers 202 with the same body for a known, an unknown and a disabled email', function () {
    Queue::fake();

    $bodies = [];
    foreach (['known@example.test', 'unknown@example.test', 'disabled@example.test'] as $i => $email) {
        $response = requestCodeFor($email, "10.0.0.{$i}")->assertStatus(202);
        $bodies[] = $response->getContent();
    }

    expect(array_unique($bodies))->toHaveCount(1)
        ->and($bodies[0])->toBe('{"data":{"status":"accepted"}}');
});

test('requesting a code runs no database query and dispatches exactly one job', function (string $email) {
    Queue::fake();
    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });

    requestCodeFor($email)->assertStatus(202);

    expect($queries)->toBe(0);
    Queue::assertPushed(SendLoginCode::class, 1);
    Queue::assertPushed(SendLoginCode::class, fn (SendLoginCode $job) => $job->email === strtolower(trim($email)));
})->with(['known' => 'Known@Example.test ', 'unknown' => 'unknown@example.test', 'disabled' => 'disabled@example.test']);

test('requesting a code rejects a malformed email with validation_failed', function (mixed $email) {
    Queue::fake();

    postJson('/api/v1/auth/login-code', ['email' => $email])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonStructure(['error' => ['fields' => ['email']]]);

    Queue::assertNothingPushed();
})->with(['text' => ['not-an-email'], 'empty' => [''], 'null' => [null], 'array' => [['an' => 'array']]]);

test('the seventh request in a minute from one IP is rate limited', function () {
    Queue::fake();

    foreach (range(1, 6) as $i) {
        requestCodeFor("person{$i}@example.test", '10.0.0.7')->assertStatus(202);
    }

    requestCodeFor('person7@example.test', '10.0.0.7')
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'rate_limited')
        ->assertHeader('Retry-After');
});

test('the fourth request in ten minutes for one email is rate limited, also for an unknown email', function (string $email) {
    Queue::fake();

    foreach (range(1, 3) as $i) {
        requestCodeFor($email, "10.0.1.{$i}")->assertStatus(202);
    }

    requestCodeFor($email, '10.0.1.4')
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'rate_limited');
    Queue::assertPushed(SendLoginCode::class, 3);
})->with(['known' => 'known@example.test', 'unknown' => 'nobody@example.test']);

test('the per-email limit allows a request again after ten minutes', function () {
    Queue::fake();

    foreach (range(1, 3) as $i) {
        requestCodeFor('known@example.test', "10.0.2.{$i}")->assertStatus(202);
    }
    requestCodeFor('known@example.test', '10.0.2.4')->assertStatus(429);

    travel(10)->minutes();
    travel(1)->seconds();

    requestCodeFor('known@example.test', '10.0.2.5')->assertStatus(202);
});
