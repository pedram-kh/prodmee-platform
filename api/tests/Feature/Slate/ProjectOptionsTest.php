<?php

use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Slate\Models\CompanyProjectFormat;
use App\Domain\Slate\Models\CompanyProjectGenre;
use App\Domain\Slate\Models\Project;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
| A company's own formats and genres (P2-01, C7; addendum A2, A4).
*/

/** @param  array<string, string>  $headers */
function addOption(array $headers, string $kind, string $name): string
{
    return jsonString(postJson("/api/v1/slate/options/$kind", ['name' => $name], $headers)->assertCreated(), 'data.id');
}

test('an owner and an admin add, rename, hide, show and delete an option', function (string $role) {
    $company = makeCompany();
    $person = memberOf($company, $role);
    $headers = actingInCompany($person, $company);

    $id = addOption($headers, 'formats', 'Telenovela');
    patchJson("/api/v1/slate/options/formats/$id", ['name' => 'Telenovela clásica'], $headers)->assertOk()->assertJsonPath('data.name', 'Telenovela clásica');
    patchJson("/api/v1/slate/options/formats/$id", ['hidden' => true], $headers)->assertOk()->assertJsonPath('data.hidden', true);
    patchJson("/api/v1/slate/options/formats/$id", ['hidden' => false], $headers)->assertOk()->assertJsonPath('data.hidden', false);
    deleteJson("/api/v1/slate/options/formats/$id", [], $headers)->assertNoContent();

    expect(inCompany($company, fn () => CompanyProjectFormat::query()->count()))->toBe(0);
})->with(['owner', 'admin']);

test('a member and an external cannot manage options (403); a member reads them, an external does not', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $id = addOption(actingInCompany($owner, $company), 'genres', 'Wuxia');

    foreach (['member', 'external'] as $role) {
        $headers = actingInCompany(memberOf($company, $role), $company);
        postJson('/api/v1/slate/options/genres', ['name' => 'Other one'], $headers)->assertForbidden();
        patchJson("/api/v1/slate/options/genres/$id", ['name' => 'X'], $headers)->assertForbidden();
        deleteJson("/api/v1/slate/options/genres/$id", [], $headers)->assertForbidden();
    }
    getJson('/api/v1/slate/options', actingInCompany(memberOf($company), $company))->assertOk()->assertJsonPath('data.genres.0.name', 'Wuxia');
    getJson('/api/v1/slate/options', actingInCompany(memberOf($company, 'external'), $company))->assertForbidden();
});

test('a name that equals a built-in label in English or Spanish is refused', function (string $kind, string $name) {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');

    postJson("/api/v1/slate/options/$kind", ['name' => $name], actingInCompany($owner, $company))
        ->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['name']]]);
})->with([['formats', 'series'], ['formats', 'Película'], ['genres', 'POLICÍACO'], ['genres', 'Sci-Fi'], ['genres', 'other']]);

test('two options with the same name in any case are refused; another company may use the name', function () {
    $a = makeCompany();
    $b = makeCompany();
    $ownerA = memberOf($a, 'owner');
    addOption(actingInCompany($ownerA, $a), 'formats', 'Telenovela');

    postJson('/api/v1/slate/options/formats', ['name' => 'TELENOVELA'], actingInCompany($ownerA, $a))->assertStatus(422);
    addOption(actingInCompany(memberOf($b, 'owner'), $b), 'formats', 'Telenovela');
});

test('the 51st option of a kind is refused', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    inCompany($company, function () {
        foreach (range(1, 50) as $i) {
            CompanyProjectGenre::query()->create(['name' => "Genre $i"]);
        }
    });

    postJson('/api/v1/slate/options/genres', ['name' => 'One more'], actingInCompany($owner, $company))->assertStatus(422);
    postJson('/api/v1/slate/options/formats', ['name' => 'Fine'], actingInCompany($owner, $company))->assertCreated();
});

test('a hidden option is refused for a new project and for a change, and kept when the project is saved', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $headers = actingInCompany($owner, $company);
    $id = addOption($headers, 'formats', 'Telenovela');
    $project = jsonString(postJson('/api/v1/projects', ['title' => 'Has it', 'format' => ['optionId' => $id]], $headers)->assertCreated(), 'data.id');
    $other = jsonString(postJson('/api/v1/projects', ['title' => 'Has not', 'format' => ['code' => 'film']], $headers)->assertCreated(), 'data.id');
    patchJson("/api/v1/slate/options/formats/$id", ['hidden' => true], $headers)->assertOk();

    postJson('/api/v1/projects', ['title' => 'New', 'format' => ['optionId' => $id]], $headers)->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['format.optionId']]]);
    patchJson("/api/v1/projects/$other", ['format' => ['optionId' => $id]], $headers)->assertStatus(422);
    patchJson("/api/v1/projects/$project", ['title' => 'Still has it', 'format' => ['optionId' => $id]], $headers)->assertOk()
        ->assertJsonPath('data.format.hidden', true)->assertJsonPath('data.format.name', 'Telenovela');
});

test('an option in use cannot be deleted (409 option_in_use), including by an archived project', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $headers = actingInCompany($owner, $company);
    $id = addOption($headers, 'genres', 'Wuxia');
    $project = jsonString(postJson('/api/v1/projects', ['title' => 'X', 'format' => ['code' => 'film'], 'genre' => ['optionId' => $id]], $headers)->assertCreated(), 'data.id');
    postJson("/api/v1/projects/$project/archive", [], $headers)->assertOk();

    deleteJson("/api/v1/slate/options/genres/$id", [], $headers)->assertStatus(409)->assertJsonPath('error.code', 'option_in_use');
    expect(getJson('/api/v1/slate/options', $headers)->json('data.genres.0.usage'))->toBe(1);
});

test('deleting an unused option removes exactly that row', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $headers = actingInCompany($owner, $company);
    $keep = addOption($headers, 'formats', 'Keep');
    $drop = addOption($headers, 'formats', 'Drop');
    addOption($headers, 'genres', 'Drop');

    deleteJson("/api/v1/slate/options/formats/$drop", [], $headers)->assertNoContent();

    expect(DB::table('company_project_formats')->pluck('id')->all())->toBe([$keep])
        ->and(DB::table('company_project_genres')->count())->toBe(1);
});

test('renaming an option changes the name on every project that uses it', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $headers = actingInCompany($owner, $company);
    $id = addOption($headers, 'formats', 'Novela');
    $one = jsonString(postJson('/api/v1/projects', ['title' => 'One', 'format' => ['optionId' => $id]], $headers), 'data.id');
    postJson('/api/v1/projects', ['title' => 'Two', 'format' => ['optionId' => $id]], $headers)->assertCreated();

    patchJson("/api/v1/slate/options/formats/$id", ['name' => 'Telenovela'], $headers)->assertOk();

    getJson("/api/v1/projects/$one", $headers)->assertJsonPath('data.format.name', 'Telenovela');
    expect(getJson('/api/v1/projects', $headers)->collect('data')->pluck('format.name')->unique()->values()->all())->toBe(['Telenovela']);
});

test('filters accept a built-in code and an option id', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $headers = actingInCompany($owner, $company);
    $id = addOption($headers, 'formats', 'Telenovela');
    postJson('/api/v1/projects', ['title' => 'Custom', 'format' => ['optionId' => $id]], $headers)->assertCreated();
    postJson('/api/v1/projects', ['title' => 'Built-in', 'format' => ['code' => 'film']], $headers)->assertCreated();

    expect(getJson("/api/v1/projects?filter[format]=$id", $headers)->collect('data')->pluck('title')->all())->toBe(['Custom'])
        ->and(getJson('/api/v1/projects?filter[format]=film', $headers)->collect('data')->pluck('title')->all())->toBe(['Built-in']);
});

test('option activity rows carry the kind and the id, never the name', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $headers = actingInCompany($owner, $company);
    $id = addOption($headers, 'formats', 'Secret name');
    patchJson("/api/v1/slate/options/formats/$id", ['name' => 'Other secret', 'hidden' => true], $headers)->assertOk();

    $rows = inCompany($company, fn () => CompanyActivity::query()->orderBy('created_at')->orderBy('id')->get());
    expect($rows->pluck('event')->all())->toBe(['slate.option_created', 'slate.option_renamed', 'slate.option_hidden'])
        ->and($rows->pluck('properties')->unique()->values()->all())->toBe([['kind' => 'format']])
        ->and($rows->pluck('subject_id')->unique()->values()->all())->toBe([$id])
        ->and(json_encode($rows->toArray()))->not->toContain('secret');
});

test('a project cannot use another company\'s format or genre: same person, an owner of both', function (string $kind) {
    $a = makeCompany();
    $b = makeCompany();
    $person = memberOf($a, 'owner');
    addMember($b, $person, 'owner');
    // The option exists and is visible to this person, in company B.
    $optionOfB = addOption(actingInCompany($person, $b), $kind.'s', 'Theirs');
    $body = ['title' => 'X', 'format' => ['code' => 'film']];
    $body[$kind] = ['optionId' => $optionOfB];

    postJson('/api/v1/projects', $body, actingInCompany($person, $a))->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ["$kind.optionId"]]]);
    postJson('/api/v1/projects', $body, actingInCompany($person, $b))->assertCreated();
    expect(inCompany($a, fn () => Project::query()->count()))->toBe(0);
})->with(['format', 'genre']);

test('company B cannot rename, hide or delete company A\'s options (404), nor list them', function () {
    $a = makeCompany();
    $b = makeCompany();
    $id = addOption(actingInCompany(memberOf($a, 'owner'), $a), 'formats', 'Of A');
    $headersB = actingInCompany(memberOf($b, 'owner'), $b);

    patchJson("/api/v1/slate/options/formats/$id", ['name' => 'Taken'], $headersB)->assertNotFound();
    patchJson("/api/v1/slate/options/formats/$id", ['hidden' => true], $headersB)->assertNotFound();
    deleteJson("/api/v1/slate/options/formats/$id", [], $headersB)->assertNotFound();
    expect(getJson('/api/v1/slate/options', $headersB)->json('data.formats'))->toBe([])
        ->and(inCompany($a, fn () => CompanyProjectFormat::query()->find($id)?->name))->toBe('Of A');
});
