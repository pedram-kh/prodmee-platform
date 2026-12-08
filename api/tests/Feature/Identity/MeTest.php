<?php

use App\Domain\Identity\Models\User;

use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;

/*
| GET /api/v1/me and PATCH /api/v1/me (P1-01, D7).
*/

/** @return array<string, string> */
function tokenFor(User $user): array
{
    return ['Authorization' => 'Bearer '.$user->createToken('web', ['*'], now()->addDays(30))->plainTextToken];
}

test('me returns the signed-in user', function () {
    $user = User::factory()->create(['email' => 'ana@example.test', 'name' => 'Ana']);

    getJson('/api/v1/me', tokenFor($user))
        ->assertOk()
        ->assertExactJson(['data' => [
            'id' => $user->id,
            'email' => 'ana@example.test',
            'name' => 'Ana',
            'accountName' => 'Ana',
            'locale' => 'en',
            'platformRole' => 'none',
            // CH-010 P3.
            'timeZone' => null,
            // P4: the writer persona (none).
            'writer' => null,
            // CH-012 (ruling H2b): whether the writer's side exists (the suites run with it on).
            'contentEnabled' => true,
        ]]);
});

test('me without a token answers 401 in the error envelope', function () {
    getJson('/api/v1/me')
        ->assertStatus(401)
        ->assertExactJson(['error' => ['code' => 'unauthenticated', 'message' => 'Sign in to continue.']]);
});

test('updating me changes name and locale', function () {
    $user = User::factory()->create();

    patchJson('/api/v1/me', ['name' => 'Ana María', 'locale' => 'es'], tokenFor($user))
        ->assertOk()
        ->assertJsonPath('data.name', 'Ana María')
        ->assertJsonPath('data.locale', 'es');

    expect($user->refresh()->name)->toBe('Ana María')
        ->and($user->locale->value)->toBe('es');
});

test('updating me rejects an unsupported locale', function (string $locale) {
    $user = User::factory()->create();

    patchJson('/api/v1/me', ['locale' => $locale], tokenFor($user))
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonStructure(['error' => ['fields' => ['locale']]]);
})->with(['pt', 'fr', 'de', '']);

test('updating me cannot change email, status or platform role', function (string $field, string $value) {
    $user = User::factory()->create(['email' => 'ana@example.test']);

    patchJson('/api/v1/me', [$field => $value], tokenFor($user))
        ->assertStatus(422)
        ->assertJsonStructure(['error' => ['fields' => [$field]]]);

    $user->refresh();
    expect($user->email)->toBe('ana@example.test')
        ->and($user->status->value)->toBe('active')
        ->and($user->platform_role->value)->toBe('none');
})->with([
    ['email', 'other@example.test'],
    ['status', 'disabled'],
    ['platformRole', 'admin'],
    ['platform_role', 'admin'],
]);
