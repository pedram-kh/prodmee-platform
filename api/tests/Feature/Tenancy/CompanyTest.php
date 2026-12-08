<?php

use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\Models\CompanySettings;
use App\Domain\Tenancy\Models\Membership;

use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;

/*
| GET /me/companies (allowlist X10), GET and PATCH /company (P1-02, D7, P7 = A).
*/

test('me/companies lists active memberships in active companies only, without X-Company', function () {
    $user = User::factory()->create();
    $beta = makeCompany(['name' => 'Beta Films']);
    $alpha = makeCompany(['name' => 'alpha studio']);
    addMember($beta, $user, 'member');
    addMember($alpha, $user, 'owner');
    makeCompany(['name' => 'Not mine']);

    getJson('/api/v1/me/companies', signedInHeaders($user))
        ->assertOk()
        // CH-012 (ruling H2a): each company says whether its Content exists (the suites run with it on).
        ->assertExactJson(['data' => [
            ['id' => $alpha->id, 'name' => 'alpha studio', 'role' => 'owner', 'logo' => null, 'contentEnabled' => true],
            ['id' => $beta->id, 'name' => 'Beta Films', 'role' => 'member', 'logo' => null, 'contentEnabled' => true],
        ]]);
});

test('me/companies omits a disabled membership and a suspended company', function () {
    $user = User::factory()->create();
    $kept = makeCompany(['name' => 'Kept']);
    addMember($kept, $user);
    addMember(makeCompany(['name' => 'Disabled here']), $user, 'admin', 'disabled');
    addMember(makeCompany(['name' => 'Suspended', 'status' => 'suspended']), $user, 'owner');

    getJson('/api/v1/me/companies', signedInHeaders($user))
        ->assertOk()
        ->assertExactJson(['data' => [['id' => $kept->id, 'name' => 'Kept', 'role' => 'member', 'logo' => null, 'contentEnabled' => true]]]);
});

test('me/companies needs a token', function () {
    getJson('/api/v1/me/companies')->assertStatus(401);
});

test('every member can see the company, its settings and their own role', function (string $role) {
    $company = makeCompany(['name' => 'Acme']);
    $user = memberOf($company, $role);

    getJson('/api/v1/company', actingInCompany($user, $company))
        ->assertOk()
        ->assertExactJson(['data' => [
            'id' => $company->id,
            'name' => 'Acme',
            'defaultLocale' => 'en',
            'defaultCurrency' => 'EUR',
            'myRole' => $role,
            'logo' => null,
            // Sícala settings (P1-06): the platform defaults, and on. CH-007 F7: no monthly budget
            // (an amount) while the company's Sícala costs are hidden, the default.
            'aiModel' => null,
            'sicalaEnabled' => true,
            // CH-010 P8: calendar subscribe links allowed, by default.
            'calendarFeedsAllowed' => true,
            // CH-012 (ruling H2a): whether the company's Content exists (the suites run with it on).
            'contentEnabled' => true,
        ]]);
})->with(['owner', 'admin', 'member', 'external']);

test('an owner and an admin can edit the company name, locale and currency', function (string $role) {
    $company = makeCompany(['name' => 'Acme']);
    $user = memberOf($company, $role);

    patchJson('/api/v1/company', ['name' => '  Acme Films ', 'defaultLocale' => 'es', 'defaultCurrency' => 'USD'], actingInCompany($user, $company))
        ->assertOk()
        ->assertJsonPath('data.name', 'Acme Films')
        ->assertJsonPath('data.defaultLocale', 'es')
        ->assertJsonPath('data.defaultCurrency', 'USD');

    expect($company->fresh()?->name)->toBe('Acme Films');
    inCompany($company, fn () => expect(CompanySettings::query()->sole()->default_currency)->toBe('USD'));
})->with(['owner', 'admin']);

test('a member and an external cannot edit the company', function (string $role) {
    $company = makeCompany(['name' => 'Acme']);
    $user = memberOf($company, $role);

    patchJson('/api/v1/company', ['name' => 'Hijacked'], actingInCompany($user, $company))
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'forbidden');

    expect($company->fresh()?->name)->toBe('Acme');
})->with(['member', 'external']);

test('an unknown currency or an inactive locale is refused', function (array $body) {
    $company = makeCompany();
    $user = memberOf($company, 'owner');

    patchJson('/api/v1/company', $body, actingInCompany($user, $company))
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed');
})->with([
    'currency' => [['defaultCurrency' => 'XYZ']],
    'lowercase currency' => [['defaultCurrency' => 'eur']],
    'locale pt (not active)' => [['defaultLocale' => 'pt']],
    'empty name' => [['name' => '']],
]);

test('a disabled member cannot reach the company', function () {
    $company = makeCompany();
    $user = memberOf($company, 'owner', [], 'disabled');
    memberOf($company, 'owner');

    getJson('/api/v1/company', actingInCompany($user, $company))->assertStatus(403)->assertJsonPath('error.code', 'company_access_denied');
    expect(inCompany($company, fn () => Membership::query()->count()))->toBe(2);
});
