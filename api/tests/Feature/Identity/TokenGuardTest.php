<?php

use App\Domain\Identity\Models\PersonalAccessToken;
use App\Domain\Identity\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

use function Pest\Laravel\getJson;

/*
| Sanctum looks a token up by the part before "|". Token ids are UUIDs, so a malformed id must be
| refused before it reaches Postgres (a uuid cast error would be a 500). P1-01, P5 = A.
*/

beforeEach(function () {
    Route::middleware(['api', 'auth:sanctum'])->get('/api/v1/__test/whoami', fn () => ['ok' => true]);
});

test('a malformed bearer token answers 401, not 500', function (string $token) {
    getJson('/api/v1/__test/whoami', ['Authorization' => 'Bearer '.$token])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
})->with([
    'not a uuid' => ['abc|xyz'],
    'uuid with a wrong secret' => [Str::uuid7()->toString().'|prodmee_wrongsecret'],
    'no pipe' => ['prodmee_justasecret'],
    'only a pipe' => ['|'],
    'sql-looking id' => ["1' or '1'='1|x"],
]);

test('a valid token is accepted and its id is a UUIDv7', function () {
    $user = User::factory()->create();
    $new = $user->createToken('web', ['*'], now()->addDays(30));

    $id = $new->accessToken->getKey();
    expect($id)->toBeString();
    assert(is_string($id));

    expect($new->accessToken)->toBeInstanceOf(PersonalAccessToken::class)
        ->and(Str::isUuid($id))->toBeTrue()
        ->and(substr($id, 14, 1))->toBe('7')
        ->and($new->plainTextToken)->toContain('|prodmee_');

    getJson('/api/v1/__test/whoami', ['Authorization' => 'Bearer '.$new->plainTextToken])->assertOk();
});

test('users are stored with a UUIDv7 key and a lowercased email', function () {
    $user = User::factory()->create(['email' => '  Mixed.Case@Example.TEST ']);

    expect($user->email)->toBe('mixed.case@example.test')
        ->and(substr($user->id, 14, 1))->toBe('7');
});

test('the database refuses an email that is not lowercase', function () {
    expect(fn () => DB::table('users')->insert([
        'id' => Str::uuid7()->toString(),
        'email' => 'Upper@Example.test',
        'name' => 'X',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});
