<?php

use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\CompanyFile;
use App\Domain\Tenancy\Models\Company;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/*
| Company files (P1-04 S3, D10): the logo belongs to the company (company_files, fail-closed scope).
| Owners and admins upload it; another company's upload or file answers 404.
*/

afterEach(fn () => clearStoragePrefixes('company-files/'));

/**
 * Uploads a fixture as the company's logo, as $user, through the API; returns the confirm body.
 *
 * @return array{id: string, status: string, reason: string|null, image: array{sm: string, lg: string}|null}
 */
function uploadLogo(User $user, Company $company, string $fixture = 'logo.png', string $type = 'image/png'): array
{
    $bytes = fixtureImage($fixture);
    /** @var array{id: string, url: string, fields: array<string, string>} $ticket */
    $ticket = postJson('/api/v1/company/logo/uploads', ['contentType' => $type, 'sizeBytes' => strlen($bytes)], actingInCompany($user, $company))
        ->assertCreated()->json('data');
    expect(postUploadForm($ticket['url'], $ticket['fields'], $bytes, $type))->toBe(204);

    /** @var array{id: string, status: string, reason: string|null, image: array{sm: string, lg: string}|null} $state */
    $state = postJson("/api/v1/company/logo/uploads/{$ticket['id']}/confirm", [], actingInCompany($user, $company))->assertStatus(202)->json('data');

    return $state;
}

test('a member and an external cannot request a logo upload; an admin and an owner can', function (string $role, int $status) {
    $company = makeCompany();
    $user = memberOf($company, $role);

    postJson('/api/v1/company/logo/uploads', ['contentType' => 'image/png', 'sizeBytes' => 100], actingInCompany($user, $company))
        ->assertStatus($status);
    expect(inCompany($company, fn () => CompanyFile::query()->count()))->toBe($status === 201 ? 1 : 0);
})->with([
    'owner' => ['owner', 201],
    'admin' => ['admin', 201],
    'member' => ['member', 403],
    'external' => ['external', 403],
]);

test('a logo over 2 MB or of another type is refused before any row is written', function (array $body, string $field) {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');

    postJson('/api/v1/company/logo/uploads', $body, actingInCompany($owner, $company))
        ->assertStatus(422)->assertJsonStructure(['error' => ['fields' => [$field]]]);
    expect(inCompany($company, fn () => CompanyFile::query()->count()))->toBe(0);
})->with([
    'over 2 MB' => [['contentType' => 'image/png', 'sizeBytes' => 2 * 1024 * 1024 + 1], 'sizeBytes'],
    'svg' => [['contentType' => 'image/svg+xml', 'sizeBytes' => 100], 'contentType'],
]);

test('a ready logo is the company logo, shown on the company and in the switcher; a new one replaces it', function () {
    $company = makeCompany(['name' => 'Acme']);
    $owner = memberOf($company, 'owner');
    $member = memberOf($company, 'member');

    $first = uploadLogo($owner, $company);
    expect($first['status'])->toBe('ready');
    expect(Company::query()->findOrFail($company->id)->logo_file_id)->toBe($first['id']);

    getJson('/api/v1/company', actingInCompany($member, $company))->assertOk()
        ->assertJsonPath('data.logo.sm', fn (string $url) => str_contains($url, "company-files/{$company->id}/{$first['id']}/sm.webp"));
    getJson('/api/v1/me/companies', signedInHeaders($member))->assertOk()
        ->assertJsonPath('data.0.logo.lg', fn (string $url) => str_contains($url, "/{$first['id']}/lg.webp"));

    $second = uploadLogo($owner, $company, 'plain.webp', 'image/webp');
    expect(Company::query()->findOrFail($company->id)->logo_file_id)->toBe($second['id'])
        ->and(inCompany($company, fn () => CompanyFile::query()->withTrashed()->findOrFail($first['id'])->deleted_at))->not->toBeNull();

    deleteJson('/api/v1/company/logo', [], actingInCompany($member, $company))->assertStatus(403);
    deleteJson('/api/v1/company/logo', [], actingInCompany($owner, $company))->assertNoContent();
    expect(Company::query()->findOrFail($company->id)->logo_file_id)->toBeNull();
    getJson('/api/v1/company', actingInCompany($member, $company))->assertJsonPath('data.logo', null);
});

test('another company\'s logo upload cannot be confirmed, polled or read (404)', function () {
    $acme = makeCompany();
    $beta = makeCompany();
    $user = memberOf($acme, 'owner');
    addMember($beta, $user, 'owner');

    $bytes = fixtureImage('logo.png');
    /** @var array{id: string, url: string, fields: array<string, string>} $ticket */
    $ticket = postJson('/api/v1/company/logo/uploads', ['contentType' => 'image/png', 'sizeBytes' => strlen($bytes)], actingInCompany($user, $acme))
        ->assertCreated()->json('data');
    expect(postUploadForm($ticket['url'], $ticket['fields'], $bytes, 'image/png'))->toBe(204);

    // Same user, owner in both, but the upload belongs to Acme: inside Beta it does not exist.
    postJson("/api/v1/company/logo/uploads/{$ticket['id']}/confirm", [], actingInCompany($user, $beta))
        ->assertNotFound()->assertJsonPath('error.code', 'upload_not_found');
    getJson("/api/v1/company/logo/uploads/{$ticket['id']}", actingInCompany($user, $beta))->assertNotFound();
    expect(Company::query()->findOrFail($beta->id)->logo_file_id)->toBeNull();

    // Inside Acme it works, and the file row is invisible from Beta.
    postJson("/api/v1/company/logo/uploads/{$ticket['id']}/confirm", [], actingInCompany($user, $acme))->assertStatus(202);
    expect(inCompany($beta, fn () => CompanyFile::query()->find($ticket['id'])))->toBeNull()
        ->and(inCompany($acme, fn () => CompanyFile::query()->find($ticket['id'])))->not->toBeNull();
});

test('another admin of the same company cannot confirm an upload they did not ask for', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $admin = memberOf($company, 'admin');
    /** @var array{id: string} $ticket */
    $ticket = postJson('/api/v1/company/logo/uploads', ['contentType' => 'image/png', 'sizeBytes' => 100], actingInCompany($owner, $company))
        ->assertCreated()->json('data');

    postJson("/api/v1/company/logo/uploads/{$ticket['id']}/confirm", [], actingInCompany($admin, $company))->assertNotFound();
});
