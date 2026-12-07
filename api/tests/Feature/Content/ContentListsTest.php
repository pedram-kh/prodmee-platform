<?php

use App\Domain\Content\Models\ContentListOption;
use App\Domain\Content\Models\Story;
use App\Domain\Content\Models\WriterProfile;
use App\Domain\Platform\Models\PlatformActivity;
use App\Domain\Slate\Models\Project;

/*
| P4 run 3 (V4, Pedram 2026-12-07): the formats and genres writers choose from, managed by the
| platform admin. The built-in ones stay; the admin adds, renames (English and Spanish), reorders
| and hides; nothing is deleted. A hidden option is not offered for a new choice and stays, with its
| name, on the stories that use it. Discover's filters show the visible options and those in use.
| Every change is on the platform log. Access for the console routes is also in AdminAccessTest.
|
| V4e (Pedram 2026-12-07, "Use 'Other'"): a deal's project takes a format or genre only when it is a
| Slate built-in code; otherwise `other` (format) or empty (genre), with the names in the notes line.
*/

/** @return array{0: array<string, string>, 1: string} the admin's headers and id */
function listsAdmin(): array
{
    [$admin] = enrolledAdmin();
    [$h] = adminHeaders($admin);

    return [$h, $admin->id];
}

/**
 * @param  array<string, string>  $headers
 * @return list<array{code: string, nameEn: string, nameEs: string, builtin: bool, hidden: bool, inUse: bool}>
 */
function listItems(array $headers, string $kind): array
{
    /** @var list<array{code: string, nameEn: string, nameEs: string, builtin: bool, hidden: bool, inUse: bool}> $items */
    $items = (array) asCall('GET', '/content-lists', $headers)->assertOk()->json($kind === 'format' ? 'data.formats' : 'data.genres');

    return $items;
}

/**
 * @param  array<string, string>  $headers
 * @return list<string>
 */
function listCodes(array $headers, string $kind, bool $visibleOnly = false): array
{
    $codes = [];
    foreach (listItems($headers, $kind) as $item) {
        if (! $visibleOnly || ! $item['hidden']) {
            $codes[] = $item['code'];
        }
    }

    return $codes;
}

/** @return list<string> the Slate's built-in codes of a kind (config) */
function slateCodes(string $kind): array
{
    /** @var list<string> $codes */
    $codes = config($kind === 'format' ? 'prodmee.slate.formats' : 'prodmee.slate.genres');

    return $codes;
}

/**
 * @param  array<string, string>  $headers
 * @return array{code: string, nameEn: string, nameEs: string, builtin: bool, hidden: bool, inUse: bool}
 */
function listItem(array $headers, string $kind, string $code): array
{
    foreach (listItems($headers, $kind) as $item) {
        if ($item['code'] === $code) {
            return $item;
        }
    }
    throw new RuntimeException("no {$kind} {$code}");
}

test('the lists start as the Slate\'s built-ins, named in both languages, for any signed-in person', function () {
    $writer = makeWriter();
    $res = asCall('GET', '/content-lists', writerHeaders($writer))->assertOk();
    expect(array_column((array) $res->json('data.formats'), 'code'))->toBe(slateCodes('format'))
        ->and(array_column((array) $res->json('data.genres'), 'code'))->toBe(slateCodes('genre'))
        ->and($res->json('data.formats.0'))->toBe(['code' => 'series', 'nameEn' => 'Series', 'nameEs' => 'Serie', 'builtin' => true, 'hidden' => false, 'inUse' => false])
        ->and(ContentListOption::query()->count())->toBe(0);

    asCall('GET', '/content-lists', [])->assertStatus(401);
});

test('add, rename, reorder, hide and show; each on the platform log; nothing deleted', function () {
    [$h, $adminId] = listsAdmin();

    $res = asCall('POST', '/admin/content-lists', $h, ['kind' => 'format', 'nameEn' => '  Podcast  series ', 'nameEs' => 'Serie de pódcast'])->assertCreated();
    expect(listItem($h, 'format', 'podcast_series'))->toBe(['code' => 'podcast_series', 'nameEn' => 'Podcast series', 'nameEs' => 'Serie de pódcast', 'builtin' => false, 'hidden' => false, 'inUse' => false])
        // The first change wrote the kind's built-ins as rows, in their order; the genres untouched.
        ->and(ContentListOption::query()->where('kind', 'format')->orderBy('position')->pluck('code')->all())->toBe([...slateCodes('format'), 'podcast_series'])
        ->and(ContentListOption::query()->where('kind', 'genre')->count())->toBe(0);

    // Rename a built-in (Spanish only) and the added one.
    asCall('PATCH', '/admin/content-lists/format/series', $h, ['nameEs' => 'Serie de ficción'])->assertOk()
        ->assertJsonPath('data.formats.0.nameEs', 'Serie de ficción')->assertJsonPath('data.formats.0.nameEn', 'Series');
    asCall('PATCH', '/admin/content-lists/format/podcast_series', $h, ['nameEn' => 'Audio series'])->assertOk();

    // Reorder: every code once.
    $order = ['podcast_series', ...slateCodes('format')];
    asCall('PUT', '/admin/content-lists/format/order', $h, ['codes' => $order])->assertOk();
    expect(listCodes($h, 'format'))->toBe($order);
    asCall('PUT', '/admin/content-lists/format/order', $h, ['codes' => ['series', 'film']])->assertStatus(422)->assertJsonValidationErrors('codes', 'error.fields');
    asCall('PUT', '/admin/content-lists/format/order', $h, ['codes' => [...$order, 'series']])->assertStatus(422);

    // Hide and show.
    asCall('PATCH', '/admin/content-lists/format/vertical', $h, ['hidden' => true])->assertOk();
    expect(in_array('vertical', listCodes($h, 'format', true), true))->toBeFalse()->and(listCodes($h, 'format'))->toContain('vertical');
    asCall('PATCH', '/admin/content-lists/format/vertical', $h, ['hidden' => false])->assertOk();
    expect(listCodes($h, 'format', true))->toContain('vertical');

    $events = PlatformActivity::query()->where('event', 'like', 'content_list.%')->orderBy('created_at')->orderBy('id')->get();
    expect($events->pluck('event')->all())->toBe([
        'content_list.option_added', 'content_list.option_renamed', 'content_list.option_renamed',
        'content_list.reordered', 'content_list.option_hidden', 'content_list.option_shown',
    ])->and($events->pluck('actor_id')->unique()->all())->toBe([$adminId])
        ->and($events->get(1)?->properties)->toBe(['kind' => 'format', 'fields' => ['name_es']])
        ->and(ContentListOption::query()->where('kind', 'format')->count())->toBe(count(slateCodes('format')) + 1);
});

test('names are validated: required, trimmed, 60 characters at most, unique in the kind and language; at most 40 options; one stays visible', function () {
    [$h] = listsAdmin();
    asCall('POST', '/admin/content-lists', $h, ['kind' => 'format', 'nameEn' => '', 'nameEs' => 'x'])->assertStatus(422)->assertJsonValidationErrors('nameEn', 'error.fields');
    asCall('POST', '/admin/content-lists', $h, ['kind' => 'format', 'nameEn' => str_repeat('a', 61), 'nameEs' => 'x'])->assertStatus(422)->assertJsonValidationErrors('nameEn', 'error.fields');
    asCall('POST', '/admin/content-lists', $h, ['kind' => 'mood', 'nameEn' => 'Dark', 'nameEs' => 'Oscuro'])->assertStatus(422)->assertJsonValidationErrors('kind', 'error.fields');
    // A name already used, in either language, ignoring case (a built-in's label included).
    asCall('POST', '/admin/content-lists', $h, ['kind' => 'genre', 'nameEn' => 'COMEDY', 'nameEs' => 'Nueva'])->assertStatus(422)->assertJsonValidationErrors('nameEn', 'error.fields');
    asCall('POST', '/admin/content-lists', $h, ['kind' => 'genre', 'nameEn' => 'New', 'nameEs' => 'comedia'])->assertStatus(422)->assertJsonValidationErrors('nameEs', 'error.fields');
    asCall('PATCH', '/admin/content-lists/genre/drama', $h, ['nameEn' => 'Comedy'])->assertStatus(422);
    asCall('PATCH', '/admin/content-lists/genre/nope', $h, ['nameEn' => 'X'])->assertNotFound();
    asCall('PATCH', '/admin/content-lists/genre/drama', $h, ['kind' => 'format'])->assertStatus(422);
    expect(PlatformActivity::query()->where('event', 'like', 'content_list.%')->count())->toBe(0);

    for ($i = count(slateCodes('genre')); $i < 40; $i++) {
        asCall('POST', '/admin/content-lists', $h, ['kind' => 'genre', 'nameEn' => "Extra $i", 'nameEs' => "Extra es $i"])->assertCreated();
    }
    asCall('POST', '/admin/content-lists', $h, ['kind' => 'genre', 'nameEn' => 'One more', 'nameEs' => 'Una más'])->assertStatus(422)->assertJsonValidationErrors('kind', 'error.fields');

    foreach (array_slice(slateCodes('format'), 1) as $code) {
        asCall('PATCH', "/admin/content-lists/format/{$code}", $h, ['hidden' => true])->assertOk();
    }
    asCall('PATCH', '/admin/content-lists/format/series', $h, ['hidden' => true])->assertStatus(422)->assertJsonValidationErrors('hidden', 'error.fields');
});

test('a non-admin is refused (404), and an admin without the second factor too', function () {
    $writer = makeWriter();
    $acme = makeCompany();
    $owner = actingInCompany(memberOf($acme, 'owner'), $acme);
    foreach ([writerHeaders($writer), $owner] as $h) {
        asCall('GET', '/admin/content-lists', $h)->assertNotFound();
        asCall('POST', '/admin/content-lists', $h, ['kind' => 'format', 'nameEn' => 'A', 'nameEs' => 'B'])->assertNotFound();
        asCall('PATCH', '/admin/content-lists/format/series', $h, ['hidden' => true])->assertNotFound();
        asCall('PUT', '/admin/content-lists/format/order', $h, ['codes' => ['series']])->assertNotFound();
    }
    [$admin] = enrolledAdmin();
    asCall('POST', '/admin/content-lists', signedInHeaders($admin), ['kind' => 'format', 'nameEn' => 'A', 'nameEs' => 'B'])->assertForbidden();
    [$stale] = adminHeaders($admin, 30);
    asCall('POST', '/admin/content-lists', $stale, ['kind' => 'format', 'nameEn' => 'A', 'nameEs' => 'B'])->assertForbidden();
    expect(ContentListOption::query()->count())->toBe(0);
});

test('a hidden option is not offered to a new story, and stays, named, on a story that uses it', function () {
    [$h] = listsAdmin();
    asCall('POST', '/admin/content-lists', $h, ['kind' => 'genre', 'nameEn' => 'Telenovela', 'nameEs' => 'Telenovela'])->assertCreated();
    $writer = makeWriter();
    $wh = writerHeaders($writer);

    // Visible: offered.
    $id = textOf(asCall('POST', '/me/stories', $wh, ['title' => 'Uses it', 'format' => 'film', 'genre' => 'telenovela', 'language' => 'es'])->assertCreated()->json('data.id'));

    asCall('PATCH', '/admin/content-lists/genre/telenovela', $h, ['hidden' => true])->assertOk();

    // Not offered for a new story, nor as a change on another.
    asCall('POST', '/me/stories', $wh, ['title' => 'New', 'format' => 'film', 'genre' => 'telenovela', 'language' => 'es'])->assertStatus(422)
        ->assertJsonValidationErrors(['genre' => 'no longer offered'], 'error.fields');
    $other = textOf(asCall('POST', '/me/stories', $wh, ['title' => 'Other', 'format' => 'film', 'language' => 'es'])->assertCreated()->json('data.id'));
    asCall('PATCH', "/me/stories/{$other}", $wh, ['genre' => 'telenovela'])->assertStatus(422);

    // Kept where used: saving the story with its value is fine; the lists still name it.
    asCall('PATCH', "/me/stories/{$id}", $wh, ['title' => 'Uses it still', 'genre' => 'telenovela'])->assertOk()->assertJsonPath('data.genre', 'telenovela');
    expect(listItem($wh, 'genre', 'telenovela'))->toMatchArray(['nameEn' => 'Telenovela', 'hidden' => true])
        ->and(Story::query()->find($id)?->genre)->toBe('telenovela');

    // A format the database once pinned to eight codes: an added one is stored (the check dropped).
    asCall('POST', '/admin/content-lists', $h, ['kind' => 'format', 'nameEn' => 'Podcast', 'nameEs' => 'Pódcast'])->assertCreated();
    asCall('POST', '/me/stories', $wh, ['title' => 'Audio', 'format' => 'podcast', 'language' => 'en'])->assertCreated()->assertJsonPath('data.format', 'podcast');
});

test('Discover: its filters are the visible options plus those in use; a hidden one in use still filters', function () {
    [$h] = listsAdmin();
    asCall('POST', '/admin/content-lists', $h, ['kind' => 'genre', 'nameEn' => 'Telenovela', 'nameEs' => 'Telenovela'])->assertCreated();
    $writer = makeWriter();
    makeStory($writer, ['title' => 'Novela', 'genre' => 'telenovela'], 'available');
    makeStory($writer, ['title' => 'Draft one', 'genre' => 'western']);
    asCall('PATCH', '/admin/content-lists/genre/telenovela', $h, ['hidden' => true])->assertOk();
    asCall('PATCH', '/admin/content-lists/genre/war', $h, ['hidden' => true])->assertOk();
    $acme = makeCompany();
    $ph = actingInCompany(memberOf($acme), $acme);

    $offered = [];
    foreach (listItems($ph, 'genre') as $g) {
        if (! $g['hidden'] || $g['inUse']) {
            $offered[] = $g['code'];
        }
    }
    expect(in_array('telenovela', $offered, true))->toBeTrue()
        ->and(in_array('war', $offered, true))->toBeFalse()
        ->and(listItem($ph, 'genre', 'western')['inUse'])->toBeFalse()
        ->and(discoverTitles($ph, 'genre=telenovela'))->toBe(['Novela']);
    asCall('GET', '/content/stories?genre=nope', $ph)->assertStatus(422);
});

test('V4e: built-in codes go to the project; an added format becomes Other and an added genre empty, both named in the notes line', function () {
    [$ah] = listsAdmin();
    asCall('POST', '/admin/content-lists', $ah, ['kind' => 'format', 'nameEn' => 'Podcast', 'nameEs' => 'Pódcast'])->assertCreated();
    asCall('POST', '/admin/content-lists', $ah, ['kind' => 'genre', 'nameEn' => 'Telenovela', 'nameEs' => 'Telenovela'])->assertCreated();
    // A renamed built-in is still the Slate's code.
    asCall('PATCH', '/admin/content-lists/format/film', $ah, ['nameEn' => 'Feature film'])->assertOk();

    [$writer, $story, $acme, $owner, $h] = dealWorld();
    $story->forceFill(['format' => 'podcast', 'genre' => 'telenovela'])->save();
    $id = makeOfferVia($story, $h);
    asCall('POST', "/me/offers/{$id}/accept", writerHeaders($writer))->assertOk();
    $project = inCompany($acme, fn () => Project::query()->where('story_id', $story->id)->sole());
    expect($project->only(['format', 'format_option_id', 'genre', 'genre_option_id']))->toBe(['format' => 'other', 'format_option_id' => null, 'genre' => null, 'genre_option_id' => null])
        ->and($project->notes)->toBe('From Prodmee Content · deal with La Pluma (Option) · Format in Content: Podcast · Genre in Content: Telenovela');

    $other = makeStory(makeWriter('Otra'), ['title' => 'Built in', 'format' => 'film', 'genre' => 'drama'], 'available');
    $id2 = makeOfferVia($other, $h);
    asCall('POST', "/me/offers/{$id2}/accept", writerHeaders(WriterProfile::query()->findOrFail($other->writer_id)))->assertOk();
    $p2 = inCompany($acme, fn () => Project::query()->where('story_id', $other->id)->sole());
    expect($p2->only(['format', 'genre']))->toBe(['format' => 'film', 'genre' => 'drama'])
        ->and($p2->notes)->toBe('From Prodmee Content · deal with Otra (Option)');
});
