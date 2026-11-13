<?php

use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function Pest\Laravel\getJson;
use function Pest\Laravel\putJson;

/*
| Colleagues' profiles (P1-04 S3, P7 = A, C1): inside the company, an active member's whole profile
| is visible whatever its visibility, under the member-list rule (externals are refused).
*/

afterEach(fn () => clearStoragePrefixes('user-files/'));

function privateProfile(User $user, string $name = 'Private Person'): void
{
    putJson('/api/v1/me/profile', [
        'displayName' => $name, 'headline' => 'Producer', 'bio' => null, 'availability' => null, 'visibility' => 'private',
        'languages' => ['es'], 'skills' => [], 'links' => [], 'roles' => ['Producer'],
        'locations' => [['country' => 'ES', 'city' => 'Madrid']], 'credits' => [['title' => 'Norte', 'role' => 'Producer', 'year' => 2021]],
    ], signedInHeaders($user))->assertOk();
}

test('a member profile is visible inside the company whatever its visibility', function (string $viewerRole) {
    $company = makeCompany();
    $target = memberOf($company, 'member');
    privateProfile($target);
    $viewer = memberOf($company, $viewerRole);
    $membership = membershipOf($company, $target);

    getJson("/api/v1/company/members/{$membership->id}/profile", actingInCompany($viewer, $company))->assertOk()
        ->assertJsonPath('data.displayName', 'Private Person')
        ->assertJsonPath('data.visibility', 'private')
        ->assertJsonPath('data.credits.0.title', 'Norte');
    // The platform route still hides it.
    getJson("/api/v1/profiles/{$target->id}", signedInHeaders($viewer))->assertNotFound();
})->with(['owner', 'admin', 'member']);

test('an external does not see other members\' profiles or photos through the company route (C1)', function () {
    $company = makeCompany();
    $target = memberOf($company, 'member');
    privateProfile($target);
    // Eligible in every way but one: same company, active, but external.
    $external = memberOf($company, 'external');

    getJson('/api/v1/company/members/'.membershipOf($company, $target)->id.'/profile', actingInCompany($external, $company))
        ->assertStatus(403)->assertJsonPath('error.code', 'forbidden');
    getJson('/api/v1/company/members', actingInCompany($external, $company))->assertStatus(403);
});

test('a member profile is 404 for a disabled member, a member of another company, and an unknown id', function () {
    $acme = makeCompany();
    $beta = makeCompany();
    $viewer = memberOf($acme, 'owner');
    addMember($beta, $viewer, 'owner');
    $disabled = memberOf($acme, 'member', [], 'disabled');
    $betaOnly = memberOf($beta, 'member');
    privateProfile($disabled);
    privateProfile($betaOnly);

    getJson('/api/v1/company/members/'.membershipOf($acme, $disabled)->id.'/profile', actingInCompany($viewer, $acme))->assertNotFound();
    // The same viewer is an owner in Beta too; Beta's membership id does not exist inside Acme.
    getJson('/api/v1/company/members/'.membershipOf($beta, $betaOnly)->id.'/profile', actingInCompany($viewer, $acme))->assertNotFound();
    getJson('/api/v1/company/members/'.Str::uuid7().'/profile', actingInCompany($viewer, $acme))->assertNotFound();
});

test('members list includes photo URLs and the card summary, with no extra queries per member', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $withPhoto = memberOf($company, 'member');
    privateProfile($withPhoto, 'With Photo');
    $bytes = fixtureImage('plain.webp');
    /** @var array{id: string, url: string, fields: array<string, string>} $ticket */
    $ticket = Pest\Laravel\postJson('/api/v1/me/profile/photo/uploads', ['contentType' => 'image/webp', 'sizeBytes' => strlen($bytes)], signedInHeaders($withPhoto))->json('data');
    postUploadForm($ticket['url'], $ticket['fields'], $bytes, 'image/webp');
    Pest\Laravel\postJson("/api/v1/me/profile/photo/uploads/{$ticket['id']}/confirm", [], signedInHeaders($withPhoto))->assertStatus(202);

    $queries = function () use ($owner, $company): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        getJson('/api/v1/company/members', actingInCompany($owner, $company))->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };
    $before = $queries();
    foreach (range(1, 4) as $i) {
        privateProfile(memberOf($company, 'member'), "Member $i");
    }
    $after = $queries();

    expect($after)->toBe($before);
    /** @var list<array{user: array{id: string}, profile: array{displayName: string, primaryRole: string|null, locations: list<mixed>, creditCount: int, photo: array{sm: string}}}> $rows */
    $rows = getJson('/api/v1/company/members', actingInCompany($owner, $company))->assertOk()->json('data');
    $row = collect($rows)->firstWhere('user.id', $withPhoto->id);
    assert(is_array($row));
    expect($row['profile']['displayName'])->toBe('With Photo')
        ->and($row['profile']['primaryRole'])->toBe('Producer')
        ->and($row['profile']['locations'])->toBe([['country' => 'ES', 'city' => 'Madrid']])
        ->and($row['profile']['creditCount'])->toBe(1)
        ->and($row['profile']['photo']['sm'])->toContain("/{$ticket['id']}/sm.webp");
});
