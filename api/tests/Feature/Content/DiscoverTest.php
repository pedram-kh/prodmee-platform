<?php

use App\Domain\Content\Services\Discover;
use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Domain\Tenancy\Models\Company;

use function Pest\Laravel\getJson;
use function Pest\Laravel\travel;

/*
| P4 run 1 (P5 = A; Clearance Q4, Q5): Discover. Owners, admins and members only (never an external,
| a partner, or a suspended company). Only published stories of an active, enabled writer. The search
| covers public fields only (title, logline, tagline, genre, format, language): never a gated
| document's name or text, never the concept. A gated material is listed with a lock and gives no
| link; a public one a 60-second link, checked on every request.
*/

afterEach(fn () => clearStoragePrefixes('user-files/'));

/** @return array{acme: Company, h: array<string, string>} */
function producer(string $role = 'member'): array
{
    $acme = makeCompany(['name' => 'Acme']);
    $person = memberOf($acme, $role);

    return ['acme' => $acme, 'h' => actingInCompany($person, $acme)];
}

test('Q5: owners, admins and members see Discover; an external is refused', function (string $role, int $status) {
    makeStory(makeWriter(), ['title' => 'Live'], 'available');
    $p = producer($role);

    getJson('/api/v1/content/stories', $p['h'])->assertStatus($status);
})->with([
    'owner' => ['owner', 200],
    'admin' => ['admin', 200],
    'member' => ['member', 200],
    'external' => ['external', 403],
]);

test('Q5: an external is refused a story page and a link too', function () {
    $writer = makeWriter();
    $story = makeStory($writer, [], 'available');
    $p = producer('external');

    getJson("/api/v1/content/stories/{$story->id}", $p['h'])->assertForbidden();
    app('auth')->forgetGuards();
    getJson("/api/v1/content/stories/{$story->id}/documents/".fake()->uuid().'/link', $p['h'])->assertForbidden();
});

test('Q5: a partner person, in the owner company, is refused; a suspended company is refused', function () {
    $story = makeStory(makeWriter(), [], 'available');
    $acme = makeCompany(['name' => 'Acme']);
    $beta = makeCompany(['name' => 'Beta']);
    $partner = memberOf($beta, 'owner');
    makePartnership(makeProject($acme), $beta);

    // A partner's people are not members of the owner company: X-Company Acme is refused.
    getJson('/api/v1/content/stories', actingInCompany($partner, $acme))->assertForbidden();

    $suspended = makeCompany(['name' => 'Gone', 'status' => CompanyStatus::Suspended]);
    $member = memberOf($suspended, 'owner');
    app('auth')->forgetGuards();
    getJson('/api/v1/content/stories', actingInCompany($member, $suspended))->assertForbidden();
    app('auth')->forgetGuards();
    getJson("/api/v1/content/stories/{$story->id}", actingInCompany($member, $suspended))->assertForbidden();
});

test('no company, no Discover: a writer without a company gets 4xx', function () {
    $writer = makeWriter();
    makeStory($writer, [], 'available');
    expect(getJson('/api/v1/content/stories', writerHeaders($writer))->status())->toBeGreaterThanOrEqual(400)->toBeLessThan(500);
});

test('only published stories: a draft and a withdrawn one are never listed nor opened', function () {
    $writer = makeWriter();
    makeStory($writer, ['title' => 'Live'], 'available');
    $draft = makeStory($writer, ['title' => 'Draft']);
    $gone = makeStory($writer, ['title' => 'Gone'], 'withdrawn');
    $p = producer();

    expect(discoverTitles($p['h']))->toBe(['Live']);
    foreach ([$draft, $gone] as $s) {
        app('auth')->forgetGuards();
        getJson("/api/v1/content/stories/{$s->id}", $p['h'])->assertNotFound();
    }
});

test('Q5: a paused writer\'s stories and a disabled account\'s stories disappear', function () {
    $paused = makeWriter('Paused', [], 'paused');
    makeStory($paused, ['title' => 'From a paused writer'], 'available');
    $blocked = makeWriter('Blocked', ['status' => 'disabled']);
    $b = makeStory($blocked, ['title' => 'From a disabled account'], 'available');
    makeStory(makeWriter(), ['title' => 'Live'], 'available');
    $p = producer();

    expect(discoverTitles($p['h']))->toBe(['Live']);
    app('auth')->forgetGuards();
    getJson("/api/v1/content/stories/{$b->id}", $p['h'])->assertNotFound();
});

test('search covers title, logline, tagline, genre, format and language, accent- and case-blind, by prefix', function () {
    $w = makeWriter();
    makeStory($w, ['title' => 'La Frontera', 'logline' => 'Dos contrabandistas.', 'genre' => 'thriller', 'format' => 'series', 'language' => 'es'], 'available');
    makeStory($w, ['title' => 'Harbour', 'logline' => 'A fisherman.', 'tagline' => 'Salt and rope', 'genre' => 'drama', 'format' => 'film', 'language' => 'en'], 'available');
    $p = producer();

    expect(discoverTitles($p['h'], 'q=front'))->toBe(['La Frontera'])
        ->and(discoverTitles($p['h'], 'q='.rawurlencode('CONTRABANDÍSTAS')))->toBe(['La Frontera'])
        ->and(discoverTitles($p['h'], 'q=rope'))->toBe(['Harbour'])
        ->and(discoverTitles($p['h'], 'q=thriller'))->toBe(['La Frontera'])
        ->and(discoverTitles($p['h'], 'q=film'))->toBe(['Harbour'])
        ->and(discoverTitles($p['h'], 'q=es'))->toBe(['La Frontera'])
        ->and(discoverTitles($p['h'], 'q=nothing+here'))->toBe([]);
});

test('filters: format, genre, stage, language, status', function () {
    $w = makeWriter();
    makeStory($w, ['title' => 'A', 'format' => 'series', 'genre' => 'drama', 'language' => 'es', 'production_stage' => 'script'], 'available');
    makeStory($w, ['title' => 'B', 'format' => 'film', 'genre' => 'comedy', 'language' => 'en', 'production_stage' => 'pilot'], 'negotiating');
    $p = producer();

    expect(discoverTitles($p['h'], 'format=film'))->toBe(['B'])
        ->and(discoverTitles($p['h'], 'genre=drama'))->toBe(['A'])
        ->and(discoverTitles($p['h'], 'stage=pilot'))->toBe(['B'])
        ->and(discoverTitles($p['h'], 'language=es'))->toBe(['A'])
        ->and(discoverTitles($p['h'], 'status=negotiating'))->toBe(['B']);
    app('auth')->forgetGuards();
    getJson('/api/v1/content/stories?status=draft', $p['h'])->assertStatus(422);
});

test('Q4: the concept, a gated document\'s name and its text are never searchable', function () {
    $writer = makeWriter();
    $story = makeStory($writer, ['title' => 'Plain', 'concept' => 'Zanzibar treasure'], 'available');
    uploadMaterial($story, writerHeaders($writer), pdfBytes(1, 'Quetzalcoatl secret'), 'Kilimanjaro bible', 'gated', 'bible')->assertStatus(202);
    $p = producer();

    expect(discoverTitles($p['h'], 'q=zanzibar'))->toBe([])
        ->and(discoverTitles($p['h'], 'q=kilimanjaro'))->toBe([])
        ->and(discoverTitles($p['h'], 'q=quetzalcoatl'))->toBe([])
        ->and(discoverTitles($p['h'], 'q=plain'))->toBe(['Plain']);
});

test('the search terms never reach the query syntax', function (string $q) {
    makeStory(makeWriter(), ['title' => 'Live'], 'available');
    getJson('/api/v1/content/stories?q='.rawurlencode($q), producer()['h'])->assertOk();
})->with(['a & b | !c', "'); drop table stories; --", ':*:*', '((((', '\\']);

test('tsquery keeps letters and digits, eight words at most', function () {
    expect(Discover::tsquery("a&b | c:* d'e"))->toBe('a:* & b:* & c:* & d:* & e:*')
        ->and(Discover::tsquery('!!!'))->toBeNull()
        ->and(substr_count((string) Discover::tsquery('1 2 3 4 5 6 7 8 9 10'), ':*'))->toBe(8);
});

test('Discover pages 24 at a time, newest first, with the writer\'s pen name only', function () {
    $w = makeWriter('La Pluma', ['email' => 'hidden@example.com', 'name' => 'Hidden Name']);
    foreach (range(1, 25) as $i) {
        makeStory($w, ['title' => "S{$i}"], 'available');
        travel(1)->seconds();
    }
    $first = getJson('/api/v1/content/stories', producer()['h'])->assertOk();

    $body = (string) $first->getContent();
    expect($first->json('data'))->toHaveCount(24)
        ->and($first->json('data.0.title'))->toBe('S25')
        ->and($first->json('data.0.penName'))->toBe('La Pluma')
        ->and(str_contains($body, 'hidden@example.com') || str_contains($body, 'Hidden Name'))->toBeFalse()
        ->and(is_string($first->json('meta.next_cursor')))->toBeTrue();
});
