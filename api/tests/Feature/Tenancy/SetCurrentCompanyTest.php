<?php

use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\Models\Membership;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

use function Pest\Laravel\getJson;

/*
| SetCurrentCompany: setter S1 and allowlist row X9 (tenancy.md). D3, D8, P12 = A.
*/

beforeEach(function () {
    Route::middleware(['api', 'auth:sanctum', 'company'])->prefix('api/v1/_probe')->group(function () {
        Route::get('/current', fn (CurrentCompany $c) => ['data' => ['company' => $c->id(), 'role' => $c->role()]]);
        Route::get('/memberships/{membership}', fn (Membership $membership) => ['data' => $membership->id]);
    });
});

/**
 * The single body for every reason (P12 = A).
 *
 * @return array{error: array{code: string, message: string}}
 */
function accessDenied(): array
{
    return ['error' => ['code' => 'company_access_denied', 'message' => "You don't have access to this company."]];
}

test('a company route without X-Company answers 403 company_access_denied', function () {
    $user = User::factory()->create();

    getJson('/api/v1/_probe/current', signedInHeaders($user))->assertStatus(403)->assertExactJson(accessDenied());
});

test('a malformed X-Company answers 403 and runs no query on company_user', function () {
    $user = User::factory()->create();
    $headers = actingInCompany($user, "not-a-uuid'; drop table companies;--");
    DB::flushQueryLog();
    DB::enableQueryLog();

    getJson('/api/v1/_probe/current', $headers)->assertStatus(403)->assertExactJson(accessDenied());

    $companyQueries = array_filter(DB::getQueryLog(), fn (array $q) => str_contains($q['query'], 'company_user'));
    expect($companyQueries)->toBe([]);
});

test('an unknown company id answers 403', function () {
    $user = User::factory()->create();

    getJson('/api/v1/_probe/current', actingInCompany($user, (string) Str::uuid7()))->assertStatus(403)->assertExactJson(accessDenied());
});

test('a company the user is not a member of answers 403 with the same body', function () {
    $a = makeCompany();
    $b = makeCompany();
    // Company A has members: a check that ignored the user would find one of them (BR3).
    memberOf($a, 'owner');
    memberOf($a, 'member');
    $user = memberOf($b, 'owner');

    getJson('/api/v1/_probe/current', actingInCompany($user, $a))->assertStatus(403)->assertExactJson(accessDenied());
});

test('a disabled membership answers 403 on the very next request', function () {
    $a = makeCompany();
    $user = memberOf($a, 'admin');
    $headers = actingInCompany($user, $a);

    getJson('/api/v1/_probe/current', $headers)->assertOk();
    inCompany($a, fn () => Membership::query()->where('user_id', $user->id)->update(['status' => 'disabled']));

    getJson('/api/v1/_probe/current', $headers)->assertStatus(403)->assertExactJson(accessDenied());
});

test('a suspended company answers 403', function () {
    $a = makeCompany(['status' => 'suspended']);
    $user = memberOf($a, 'owner');

    getJson('/api/v1/_probe/current', actingInCompany($user, $a))->assertStatus(403)->assertExactJson(accessDenied());
});

test('an active member gets 200 and the scope is set to the header\'s company', function () {
    $a = makeCompany();
    $user = memberOf($a, 'admin');

    getJson('/api/v1/_probe/current', actingInCompany($user, $a))
        ->assertOk()
        ->assertExactJson(['data' => ['company' => $a->id, 'role' => 'admin']]);
});

test('route model binding of a company-owned model runs after the membership check', function () {
    $a = makeCompany();
    $user = memberOf($a);
    $membershipId = (string) inCompany($a, fn () => Membership::query()->where('user_id', $user->id)->firstOrFail()->id);

    // Binding before the middleware would query Membership with no current company (500).
    getJson("/api/v1/_probe/memberships/{$membershipId}", actingInCompany($user, $a))
        ->assertOk()
        ->assertJsonPath('data', $membershipId);
});

test('X-Company is ignored on routes that are not company routes', function () {
    $user = User::factory()->create();

    getJson('/api/v1/me', actingInCompany($user, 'not-a-uuid'))->assertOk()->assertJsonPath('data.id', $user->id);
});
