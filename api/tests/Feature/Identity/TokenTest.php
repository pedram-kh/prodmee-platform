<?php

use App\Domain\Identity\Actions\DisableUser;
use App\Domain\Identity\Models\User;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;

/*
| Tokens (P1-01, D7, P1 = A): 30 days, revocable, all revoked on disable.
*/

/** @return array<string, string> */
function bearer(string $token): array
{
    return ['Authorization' => 'Bearer '.$token];
}

test('a token stops working after its lifetime', function () {
    $user = User::factory()->create();
    $token = $user->createToken('web', ['*'], now()->addDays(30))->plainTextToken;

    getJson('/api/v1/me', bearer($token))->assertOk();
    app('auth')->forgetGuards();

    travel(30)->days();
    travel(1)->minutes();

    getJson('/api/v1/me', bearer($token))->assertStatus(401)->assertJsonPath('error.code', 'unauthenticated');
});

test('a token without its own expiry is still capped at 30 days', function () {
    $user = User::factory()->create();
    $token = $user->createToken('web')->plainTextToken;

    travel(30)->days();
    travel(1)->minutes();

    getJson('/api/v1/me', bearer($token))->assertStatus(401);
});

test('a revoked token is refused', function () {
    $user = User::factory()->create();
    $token = $user->createToken('web', ['*'], now()->addDays(30))->plainTextToken;

    postJson('/api/v1/auth/logout', [], bearer($token))->assertNoContent();
    app('auth')->forgetGuards();

    getJson('/api/v1/me', bearer($token))->assertStatus(401);
});

test('logout revokes only the current token', function () {
    $user = User::factory()->create();
    $laptop = $user->createToken('web', ['*'], now()->addDays(30))->plainTextToken;
    $phone = $user->createToken('web', ['*'], now()->addDays(30))->plainTextToken;

    postJson('/api/v1/auth/logout', [], bearer($laptop))->assertNoContent();
    app('auth')->forgetGuards();

    getJson('/api/v1/me', bearer($laptop))->assertStatus(401);
    app('auth')->forgetGuards();
    getJson('/api/v1/me', bearer($phone))->assertOk();
});

test('disabling a user revokes all their tokens', function () {
    $user = User::factory()->create();
    $one = $user->createToken('web', ['*'], now()->addDays(30))->plainTextToken;
    $two = $user->createToken('web', ['*'], now()->addDays(30))->plainTextToken;

    expect(app(DisableUser::class)($user))->toBe(2);

    foreach ([$one, $two] as $token) {
        app('auth')->forgetGuards();
        getJson('/api/v1/me', bearer($token))->assertStatus(401);
    }
});

test('a token of a disabled user is refused even if it was not deleted', function () {
    $user = User::factory()->create();
    $token = $user->createToken('web', ['*'], now()->addDays(30))->plainTextToken;
    $user->forceFill(['status' => 'disabled'])->save();

    getJson('/api/v1/me', bearer($token))->assertStatus(401);
});
