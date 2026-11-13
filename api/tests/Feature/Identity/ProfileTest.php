<?php

use App\Domain\Identity\Models\Profile;
use App\Domain\Identity\Models\ProfileCredit;
use App\Domain\Identity\Models\ProfileLocation;
use App\Domain\Identity\Models\ProfileRole;
use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\UserFile;
use Illuminate\Support\Str;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\json;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

/*
| Profiles (P1-04 S2, D2, D3): your own profile, saved whole; another person's if visible; your
| photo through the upload flow (real objects in the SeaweedFS test bucket; the queue is sync).
*/

afterEach(fn () => clearStoragePrefixes('user-files/'));

/**
 * A valid whole profile.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function profilePayload(array $overrides = []): array
{
    /** @var array<string, mixed> */
    return array_replace([
        'displayName' => 'Lucía Pérez',
        'headline' => 'Producer, Madrid and Mexico City',
        'bio' => 'Twenty years in co-productions.',
        'availability' => 'Available from August',
        'visibility' => 'private',
        'languages' => ['es', 'en'],
        'skills' => ['Co-production', 'Packaging'],
        'links' => ['imdb' => 'https://www.imdb.com/name/nm0000001/', 'linkedin' => null, 'instagram' => null,
            'facebook' => null, 'vimeo' => 'https://vimeo.com/lucia', 'website' => 'https://lucia.example'],
        'roles' => ['Producer', 'Line producer'],
        'locations' => [['country' => 'ES', 'city' => 'Madrid'], ['country' => 'MX', 'city' => 'Mexico City']],
        'credits' => [['title' => 'Sin Permiso', 'role' => 'Producer · Feature', 'year' => 2024], ['title' => 'Norte', 'role' => 'Line producer', 'year' => null]],
    ], $overrides);
}

/**
 * Uploads a fixture as $user's photo through the API and returns the confirm response body.
 *
 * @return array{id: string, status: string, reason: string|null, image: array{sm: string, lg: string}|null}
 */
function uploadProfilePhoto(User $user, string $fixture, string $type): array
{
    $bytes = fixtureImage($fixture);
    /** @var array{id: string, url: string, fields: array<string, string>} $ticket */
    $ticket = postJson('/api/v1/me/profile/photo/uploads', ['contentType' => $type, 'sizeBytes' => strlen($bytes)], signedInHeaders($user))
        ->assertCreated()->json('data');
    expect(postUploadForm($ticket['url'], $ticket['fields'], $bytes, $type))->toBe(204);

    /** @var array{id: string, status: string, reason: string|null, image: array{sm: string, lg: string}|null} $state */
    $state = postJson("/api/v1/me/profile/photo/uploads/{$ticket['id']}/confirm", [], signedInHeaders($user))->assertStatus(202)->json('data');

    return $state;
}

test('GET me/profile without a profile returns a default and writes no row', function () {
    $user = User::factory()->create(['name' => 'Ana García']);

    getJson('/api/v1/me/profile', signedInHeaders($user))->assertOk()
        ->assertJsonPath('data.saved', false)
        ->assertJsonPath('data.displayName', 'Ana García')
        ->assertJsonPath('data.visibility', 'private')
        ->assertJsonPath('data.photo', null)
        ->assertJsonPath('data.links.website', null);

    expect(Profile::query()->count())->toBe(0);
});

test('PUT me/profile saves the whole document and returns it', function () {
    $user = User::factory()->create();

    putJson('/api/v1/me/profile', profilePayload(), signedInHeaders($user))->assertOk()
        ->assertJsonPath('data.saved', true)
        ->assertJsonPath('data.displayName', 'Lucía Pérez')
        ->assertJsonPath('data.languages', ['es', 'en'])
        ->assertJsonPath('data.roles', ['Producer', 'Line producer'])
        ->assertJsonPath('data.locations.1', ['country' => 'MX', 'city' => 'Mexico City'])
        ->assertJsonPath('data.credits.0', ['title' => 'Sin Permiso', 'role' => 'Producer · Feature', 'year' => 2024, 'source' => 'manual', 'verified' => false])
        ->assertJsonPath('data.links.vimeo', 'https://vimeo.com/lucia');

    // Saving again with shorter lists replaces them.
    putJson('/api/v1/me/profile', profilePayload(['roles' => ['Producer'], 'credits' => [], 'skills' => []]), signedInHeaders($user))->assertOk()
        ->assertJsonPath('data.roles', ['Producer'])
        ->assertJsonPath('data.credits', [])
        ->assertJsonPath('data.skills', []);
    expect(Profile::query()->count())->toBe(1);
});

test('saving replaces only my own roles, locations and credits', function () {
    $me = User::factory()->create();
    $other = User::factory()->create();
    putJson('/api/v1/me/profile', profilePayload(), signedInHeaders($other))->assertOk();
    $theirs = Profile::query()->where('user_id', $other->id)->firstOrFail();
    $counts = fn () => [
        ProfileRole::query()->where('profile_id', $theirs->id)->count(),
        ProfileLocation::query()->where('profile_id', $theirs->id)->count(),
        ProfileCredit::query()->where('profile_id', $theirs->id)->count(),
    ];
    expect($counts())->toBe([2, 2, 2]);

    putJson('/api/v1/me/profile', profilePayload(), signedInHeaders($me))->assertOk();
    putJson('/api/v1/me/profile', profilePayload(['roles' => [], 'locations' => [], 'credits' => []]), signedInHeaders($me))->assertOk();

    expect($counts())->toBe([2, 2, 2]);
});

test('every limit is enforced', function (array $overrides, string $field) {
    /** @var array<string, mixed> $overrides */
    $user = User::factory()->create();

    putJson('/api/v1/me/profile', profilePayload($overrides), signedInHeaders($user))
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonStructure(['error' => ['fields' => [$field]]]);
    expect(Profile::query()->count())->toBe(0);
})->with([
    'no name' => [['displayName' => ''], 'displayName'],
    'name too long' => [['displayName' => str_repeat('a', 121)], 'displayName'],
    'headline too long' => [['headline' => str_repeat('a', 121)], 'headline'],
    'bio too long' => [['bio' => str_repeat('a', 2001)], 'bio'],
    'availability too long' => [['availability' => str_repeat('a', 161)], 'availability'],
    'seven languages' => [['languages' => ['es', 'en', 'fr', 'de', 'it', 'pt', 'ca']], 'languages'],
    'unknown language' => [['languages' => ['xx']], 'languages.0'],
    'duplicate language' => [['languages' => ['es', 'es']], 'languages.0'],
    'twenty-one skills' => [['skills' => array_map(fn ($i) => "Skill $i", range(1, 21))], 'skills'],
    'skill too long' => [['skills' => [str_repeat('a', 41)]], 'skills.0'],
    'duplicate skill, other case' => [['skills' => ['Packaging', 'packaging']], 'skills.0'],
    'six roles' => [['roles' => ['A', 'B', 'C', 'D', 'E', 'F']], 'roles'],
    'empty role' => [['roles' => ['']], 'roles.0'],
    'role too long' => [['roles' => [str_repeat('a', 61)]], 'roles.0'],
    'four locations' => [['locations' => array_fill(0, 4, ['country' => 'ES', 'city' => null])], 'locations'],
    'unknown country' => [['locations' => [['country' => 'XX', 'city' => null]]], 'locations.0.country'],
    'city too long' => [['locations' => [['country' => 'ES', 'city' => str_repeat('a', 81)]]], 'locations.0.city'],
    'fifty-one credits' => [['credits' => array_fill(0, 51, ['title' => 'T', 'role' => 'R', 'year' => null])], 'credits'],
    'credit without title' => [['credits' => [['title' => '', 'role' => 'R', 'year' => null]]], 'credits.0.title'],
    'credit year too early' => [['credits' => [['title' => 'T', 'role' => 'R', 'year' => 1899]]], 'credits.0.year'],
    'credit year too late' => [['credits' => [['title' => 'T', 'role' => 'R', 'year' => (int) date('Y') + 6]]], 'credits.0.year'],
    'unknown link key' => [['links' => ['tiktok' => 'https://tiktok.com/@x']], 'links'],
    'visibility unknown' => [['visibility' => 'everyone'], 'visibility'],
]);

test('source and verified cannot be set by the client', function () {
    $user = User::factory()->create();

    putJson('/api/v1/me/profile', profilePayload(['credits' => [['title' => 'T', 'role' => 'R', 'year' => 2020, 'verified' => true]]]), signedInHeaders($user))
        ->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['credits.0']]]);
    putJson('/api/v1/me/profile', profilePayload(['credits' => [['title' => 'T', 'role' => 'R', 'year' => 2020, 'source' => 'imdb']]]), signedInHeaders($user))
        ->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['credits.0']]]);
    expect(ProfileCredit::query()->count())->toBe(0);
});

test('links must be https and on their own host', function (string $key, string $url, bool $ok) {
    $user = User::factory()->create();
    $links = profilePayload()['links'];
    assert(is_array($links));
    $links[$key] = $url;

    $response = putJson('/api/v1/me/profile', profilePayload(['links' => $links]), signedInHeaders($user));
    $ok ? $response->assertOk() : $response->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ["links.$key"]]]);
})->with([
    'imdb on imdb.com' => ['imdb', 'https://www.imdb.com/name/nm1/', true],
    'imdb over http' => ['imdb', 'http://www.imdb.com/name/nm1/', false],
    'imdb on another host' => ['imdb', 'https://imdb.com.evil.example/x', false],
    'linkedin subdomain' => ['linkedin', 'https://es.linkedin.com/in/x', true],
    'instagram javascript' => ['instagram', 'javascript:alert(1)', false],
    'website any https host' => ['website', 'https://lucia.example/portfolio', true],
    'website over http' => ['website', 'http://lucia.example', false],
]);

test('field messages are localised', function () {
    $user = User::factory()->create();

    /** @var array<string, list<string>> $en */
    $en = putJson('/api/v1/me/profile', profilePayload(['credits' => [['title' => 'T', 'role' => 'R', 'year' => 1800]]]), signedInHeaders($user) + ['Accept-Language' => 'en'])
        ->assertStatus(422)->json('error.fields');
    /** @var array<string, list<string>> $es */
    $es = putJson('/api/v1/me/profile', profilePayload(['credits' => [['title' => 'T', 'role' => 'R', 'year' => 1800]]]), signedInHeaders($user) + ['Accept-Language' => 'es'])
        ->assertStatus(422)->json('error.fields');

    expect($en['credits.0.year'][0])->toBe('The year field must be at least 1900.')
        ->and($es['credits.0.year'][0])->toBe('El campo año debe ser al menos 1900.');
});

test('a public profile is visible to any signed-in user; private and connections are 404 to others and visible to the owner', function () {
    $owner = User::factory()->create();
    $viewer = User::factory()->create();
    putJson('/api/v1/me/profile', profilePayload(['visibility' => 'public']), signedInHeaders($owner))->assertOk();

    getJson("/api/v1/profiles/{$owner->id}", signedInHeaders($viewer))->assertOk()->assertJsonPath('data.displayName', 'Lucía Pérez');

    putJson('/api/v1/me/profile', profilePayload(['visibility' => 'private']), signedInHeaders($owner))->assertOk();
    getJson("/api/v1/profiles/{$owner->id}", signedInHeaders($viewer))->assertNotFound()->assertJsonPath('error.code', 'not_found');
    getJson("/api/v1/profiles/{$owner->id}", signedInHeaders($owner))->assertOk();

    Profile::query()->where('user_id', $owner->id)->update(['visibility' => 'connections']);
    getJson("/api/v1/profiles/{$owner->id}", signedInHeaders($viewer))->assertNotFound();

    // No profile saved: private by default.
    $fresh = User::factory()->create();
    getJson("/api/v1/profiles/{$fresh->id}", signedInHeaders($viewer))->assertNotFound();
    getJson('/api/v1/profiles/'.Str::uuid7(), signedInHeaders($viewer))->assertNotFound();
});

test('connections cannot be chosen yet', function () {
    $user = User::factory()->create();

    putJson('/api/v1/me/profile', profilePayload(['visibility' => 'connections']), signedInHeaders($user))
        ->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['visibility']]]);
});

test('an unauthenticated request is 401', function (string $method, string $path) {
    json($method, $path)->assertUnauthorized();
})->with([
    ['GET', '/api/v1/me/profile'],
    ['PUT', '/api/v1/me/profile'],
    ['POST', '/api/v1/me/profile/photo/uploads'],
    ['DELETE', '/api/v1/me/profile/photo'],
    ['GET', '/api/v1/profiles/01900000-0000-7000-8000-000000000000'],
]);

test('an upload request is refused for a type outside the collection, a size over the maximum, zero bytes', function (array $body, string $field) {
    $user = User::factory()->create();

    postJson('/api/v1/me/profile/photo/uploads', $body, signedInHeaders($user))
        ->assertStatus(422)->assertJsonStructure(['error' => ['fields' => [$field]]]);
    expect(UserFile::query()->count())->toBe(0);
})->with([
    'svg' => [['contentType' => 'image/svg+xml', 'sizeBytes' => 100], 'contentType'],
    'gif' => [['contentType' => 'image/gif', 'sizeBytes' => 100], 'contentType'],
    'pdf' => [['contentType' => 'application/pdf', 'sizeBytes' => 100], 'contentType'],
    'over 8 MB' => [['contentType' => 'image/jpeg', 'sizeBytes' => 8 * 1024 * 1024 + 1], 'sizeBytes'],
    'zero bytes' => [['contentType' => 'image/jpeg', 'sizeBytes' => 0], 'sizeBytes'],
]);

test('a photo upload becomes the profile photo, creating the profile from the account name', function () {
    $user = User::factory()->create(['name' => 'Ana García']);

    $state = uploadProfilePhoto($user, 'photo-exif.jpg', 'image/jpeg');

    assert($state['image'] !== null);
    expect($state['status'])->toBe('ready')->and($state['image']['sm'])->toContain('/sm.webp');
    getJson('/api/v1/me/profile', signedInHeaders($user))->assertOk()
        ->assertJsonPath('data.saved', true)
        ->assertJsonPath('data.displayName', 'Ana García')
        ->assertJsonPath('data.photo.lg', $state['image']['lg']);
    getJson("/api/v1/me/profile/photo/uploads/{$state['id']}", signedInHeaders($user))->assertOk()->assertJsonPath('data.status', 'ready');
    getJson("/api/v1/me/profile/photo/uploads/{$state['id']}", signedInHeaders(User::factory()->create()))->assertNotFound()
        ->assertJsonPath('error.code', 'upload_not_found');
});

test('a ready photo replaces the previous one, which is soft-deleted (row kept, deleted_at set)', function () {
    $user = User::factory()->create();
    $first = uploadProfilePhoto($user, 'photo-exif.jpg', 'image/jpeg');
    $second = uploadProfilePhoto($user, 'plain.webp', 'image/webp');

    expect(Profile::query()->where('user_id', $user->id)->value('photo_file_id'))->toBe($second['id']);
    $old = UserFile::query()->withTrashed()->findOrFail($first['id']);
    expect($old->deleted_at)->not->toBeNull()->and($old->purged_at)->toBeNull();

    deleteJson('/api/v1/me/profile/photo', [], signedInHeaders($user))->assertNoContent();
    expect(Profile::query()->where('user_id', $user->id)->value('photo_file_id'))->toBeNull()
        ->and(UserFile::query()->withTrashed()->findOrFail($second['id'])->deleted_at)->not->toBeNull();
    getJson('/api/v1/me/profile', signedInHeaders($user))->assertJsonPath('data.photo', null);
});

test('a rejected photo answers its reason and leaves the profile unchanged', function () {
    $user = User::factory()->create();
    $state = uploadProfilePhoto($user, 'bomb.png', 'image/png');

    expect($state['status'])->toBe('rejected')->and($state['reason'])->toBe('too_many_pixels')
        ->and(Profile::query()->where('user_id', $user->id)->exists())->toBeFalse();
});
