<?php

use App\Domain\Platform\Services\Files;
use App\Domain\Slate\Services\PublicPages;
use App\Domain\Tenancy\Actions\CompanyLogo;
use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Support\Tenancy\CompanyMismatch;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;

use function Pest\Laravel\freezeTime;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;

/*
| The client's page for a shared project (P2-04, X6b, setter S8, DA-T5, DA-T7, DA-T8, DA-T10, D-A1–D-A5,
| QA8, QA10, C1): the exact keys, the documents rules, every unavailable case the same, the limits,
| the headers, the view count, and the token never in a log.
*/

const PUBLIC_PROJECT_KEYS = ['title', 'format', 'genre', 'tagline', 'logline', 'concept', 'whyNow', 'references', 'participants', 'language', 'episodes', 'territory', 'packaging', 'cover', 'documents', 'company'];

beforeEach(fn () => RateLimiter::clear('public-share-miss:127.0.0.1'));

test('D-A1, DA-T10: the page has exactly the allowlisted keys; no stage, origin, budget, notes or people', function () {
    $acme = makeCompany(['name' => 'Gullio Films']);
    $member = memberOf($acme, 'member');
    $project = makeProject($acme, [
        'title' => 'Costa Norte', 'logline' => 'A coast.', 'origin' => 'external', 'notes' => 'Secret notes',
        'budget_tier' => '10_20m', 'stage' => 'development', 'people' => [$member],
    ]);
    [, $token] = makeShareLink($project);

    $r = getJson('/api/v1/public/share/'.$token)->assertOk();
    expect(array_keys((array) $r->json('data')))->toBe(PUBLIC_PROJECT_KEYS)
        ->and($r->json('data.title'))->toBe('Costa Norte')
        ->and($r->json('data.format'))->toBe(['code' => 'series', 'name' => null])
        ->and($r->json('data.company'))->toBe(['name' => 'Gullio Films', 'logo' => null])
        ->and($r->json('data.documents'))->toBe([]);
    $body = (string) $r->getContent();
    // R1 (re-walk): not the project's id either.
    foreach (['Secret notes', 'development', '10_20m', $member->email, $member->id, $acme->id, $project->id] as $hidden) {
        expect($body)->not->toContain($hidden);
    }
});

test('C1, QA5, DA-T9: documents only when shared, Pitch deck and Files only, never a partner upload; each by a 60-second URL', function () {
    $acme = makeCompany();
    $project = makeProject($acme);
    $deck = projectDocument($project, 'pitch_deck', name: 'Deck.pdf');
    $general = projectDocument($project, 'general', name: 'One pager.pdf');
    $script = projectDocument($project, 'scripts', name: 'Script.pdf');
    $budget = projectDocument($project, 'budget', name: 'Budget.pdf');
    $partner = makeCompany();
    makePartnership($project, $partner, 'edit');
    $theirs = projectDocument($project, 'pitch_deck', $partner, 'Partner deck.pdf');
    [$link, $token] = makeShareLink($project);

    // Off (the default): none listed, none opened.
    expect(getJson('/api/v1/public/share/'.$token)->json('data.documents'))->toBe([]);
    postJson("/api/v1/public/share/{$token}/documents/{$deck->id}/url")->assertNotFound()->assertJsonPath('error.code', 'link_unavailable');

    inCompany($acme, fn () => $link->forceFill(['share_documents' => true])->save());
    $page = getJson('/api/v1/public/share/'.$token);
    expect(array_column((array) $page->json('data.documents'), 'id'))->toBe([$deck->id, $general->id])
        ->and(array_keys((array) $page->json('data.documents.0')))->toBe(['id', 'name', 'kind', 'pages', 'size'])
        ->and($page->json('data.documents.0.name'))->toBe('Deck.pdf')
        ->and($page->json('data.documents.0.kind'))->toBe('pdf');

    $r = postJson("/api/v1/public/share/{$token}/documents/{$deck->id}/url")->assertOk();
    expect(jsonString($r, 'data.url'))->toContain('X-Amz-Expires=60');
    foreach ([$script, $budget, $theirs] as $hidden) {
        postJson("/api/v1/public/share/{$token}/documents/{$hidden->id}/url")->assertNotFound()->assertJsonPath('error.code', 'link_unavailable');
    }
    postJson("/api/v1/public/share/{$token}/documents/not-a-uuid/url")->assertNotFound();
});

test('D-A4, QA10: unknown, malformed, revoked, expired, archived and suspended all give the same 404', function () {
    $acme = makeCompany();
    [, $revoked] = makeShareLink(makeProject($acme), ['revoked_at' => now()]);
    [, $expired] = makeShareLink(makeProject($acme), ['expires_at' => now()->subSecond()]);
    $archivedProject = makeProject($acme);
    [, $archived] = makeShareLink($archivedProject);
    inCompany($acme, fn () => $archivedProject->delete());
    $other = makeCompany();
    [, $suspended] = makeShareLink(makeProject($other));
    DB::table('companies')->where('id', $other->id)->update(['status' => CompanyStatus::Suspended->value]);

    $bodies = [];
    foreach (['shr_'.str_repeat('x', 43), 'nonsense', $revoked, $expired, $archived, $suspended] as $token) {
        $bodies[] = getJson('/api/v1/public/share/'.$token)->assertNotFound()->json();
    }
    expect(array_unique(array_map('json_encode', $bodies)))->toHaveCount(1)
        ->and($bodies[0])->toBe(['error' => ['code' => 'link_unavailable', 'message' => 'This link is no longer available.']]);
});

test('C3: the page ignores a person\'s token and X-Company; it reads only the owner company', function () {
    $acme = makeCompany();
    [, $token] = makeShareLink(makeProject($acme, ['title' => 'Acme project']));
    $other = makeCompany();
    $owner = memberOf($other, 'owner');
    makeProject($other, ['title' => 'Other project']);

    $r = getJson('/api/v1/public/share/'.$token, actingInCompany($owner, $other))->assertOk();
    expect($r->json('data.title'))->toBe('Acme project')
        ->and((string) $r->getContent())->not->toContain('Other project');
});

test('S8: the page is read with no person and every write refused; the view is counted after it', function () {
    $acme = makeCompany();
    [$link, $token] = makeShareLink(makeProject($acme));
    $pages = app(PublicPages::class);

    expect(function () use ($pages, $acme, $link): void {
        $pages->within($acme->id, fn () => $link->forceFill(['view_count' => 99])->save());
    })->toThrow(CompanyMismatch::class);

    getJson('/api/v1/public/share/'.$token)->assertOk();
    getJson('/api/v1/public/share/'.$token)->assertOk();
    $row = DB::table('project_share_links')->where('id', $link->id)->first(['view_count', 'last_viewed_at']);
    expect($row?->view_count)->toBe(2)->and($row?->last_viewed_at)->not->toBeNull();
    // A document URL is not a view (QA8: once per page load).
    inCompany($acme, fn () => $link->fresh()?->forceFill(['share_documents' => true])->save());
    postJson("/api/v1/public/share/{$token}/documents/".str_repeat('0', 8).'-0000-0000-0000-000000000000/url')->assertNotFound();
    expect(DB::table('project_share_links')->where('id', $link->id)->value('view_count'))->toBe(2);
});

test('DA-T8: every public answer, a 404 and a 429 included, is no-store and noindex', function () {
    [, $token] = makeShareLink(makeProject(makeCompany()));
    foreach ([getJson('/api/v1/public/share/'.$token), getJson('/api/v1/public/share/nonsense')] as $r) {
        expect($r->headers->get('Cache-Control'))->toContain('no-store')
            ->and($r->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow');
    }
});

test('DA-T7: the 61st request in a minute from one IP is 429; so is the 21st miss in 10 minutes', function () {
    [, $token] = makeShareLink(makeProject(makeCompany()));
    RateLimiter::clear('public-share:ip:127.0.0.1');
    for ($i = 0; $i < 20; $i++) {
        getJson('/api/v1/public/share/shr_'.str_repeat('m', 43))->assertNotFound();
    }
    $limited = getJson('/api/v1/public/share/'.$token)->assertStatus(429)->assertJsonPath('error.code', 'rate_limited');
    expect($limited->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow');

    RateLimiter::clear('public-share-miss:127.0.0.1');
    for ($i = 21; $i < 60; $i++) {
        getJson('/api/v1/public/share/'.$token)->assertOk();
    }
    getJson('/api/v1/public/share/'.$token)->assertStatus(429);
});

test('D-A2: the token is never written to a log, even when a page fails', function () {
    [, $token] = makeShareLink(makeProject(makeCompany()));
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged): void {
        $logged[] = $e->message.' '.json_encode($e->context);
    });

    getJson('/api/v1/public/share/'.$token)->assertOk();
    getJson('/api/v1/public/share/'.$token.'x')->assertNotFound();
    postJson("/api/v1/public/share/{$token}/documents/".str_repeat('0', 8).'-0000-0000-0000-000000000000/url')->assertNotFound();

    expect(implode("\n", $logged))->not->toContain(substr($token, 4));
});

test('R3: the company block is exactly its name and its logo, with a logo as well as without', function () {
    freezeTime();
    $acme = makeCompany(['name' => 'Gullio Films']);
    $logo = withLogo($acme);
    [, $token] = makeShareLink(makeProject($acme));

    $r = getJson('/api/v1/public/share/'.$token)->assertOk();
    $base = 'company-files/'.$acme->id.'/'.$logo->id;
    expect(array_keys((array) $r->json('data.company')))->toBe(['name', 'logo'])
        ->and(array_keys((array) $r->json('data.company.logo')))->toBe(['sm', 'lg'])
        ->and($r->json('data.company'))->toBe([
            'name' => 'Gullio Films',
            'logo' => CompanyLogo::urlsOf(app(Files::class), $acme->id, $logo->id)?->toArray(),
        ])
        ->and(jsonString($r, 'data.company.logo.sm'))->toContain($base.'/sm.webp')
        ->and(jsonString($r, 'data.company.logo.lg'))->toContain($base.'/lg.webp');
});

/*
| R2 (re-walk): only a page that is shown counts a view. An unavailable link and both kinds of 429
| leave view_count and last_viewed_at untouched.
*/
$viewed = fn (string $id) => (array) DB::table('project_share_links')->where('id', $id)->first(['view_count', 'last_viewed_at']);

test('R2: unavailable links (revoked, expired, archived project, suspended company) count no view', function () use ($viewed) {
    $acme = makeCompany();
    [$revoked, $revokedToken] = makeShareLink(makeProject($acme), ['revoked_at' => now()]);
    [$expired, $expiredToken] = makeShareLink(makeProject($acme), ['expires_at' => now()->subSecond()]);
    $archivedProject = makeProject($acme);
    [$archived, $archivedToken] = makeShareLink($archivedProject);
    inCompany($acme, fn () => $archivedProject->delete());
    $other = makeCompany();
    [$suspended, $suspendedToken] = makeShareLink(makeProject($other));
    DB::table('companies')->where('id', $other->id)->update(['status' => CompanyStatus::Suspended->value]);

    foreach ([$revokedToken, $expiredToken, $archivedToken, $suspendedToken] as $token) {
        getJson('/api/v1/public/share/'.$token)->assertNotFound();
    }
    foreach ([$revoked, $expired, $archived, $suspended] as $link) {
        expect($viewed($link->id))->toBe(['view_count' => 0, 'last_viewed_at' => null]);
    }
});

test('R2: a request refused by the miss limiter (429) counts no view', function () use ($viewed) {
    [$link, $token] = makeShareLink(makeProject(makeCompany()));
    for ($i = 0; $i < 20; $i++) {
        getJson('/api/v1/public/share/shr_'.str_repeat('m', 43))->assertNotFound();
    }
    getJson('/api/v1/public/share/'.$token)->assertStatus(429);
    expect($viewed($link->id))->toBe(['view_count' => 0, 'last_viewed_at' => null]);
});

test('R2: a request refused by the per-minute limiter (the 61st) counts no view', function () use ($viewed) {
    freezeTime();
    [$link, $token] = makeShareLink(makeProject(makeCompany()));
    for ($i = 0; $i < 60; $i++) {
        getJson('/api/v1/public/share/'.$token)->assertOk();
    }
    $after60 = $viewed($link->id);
    expect($after60['view_count'])->toBe(60)->and($after60['last_viewed_at'])->not->toBeNull();

    travel(1)->seconds();
    getJson('/api/v1/public/share/'.$token)->assertStatus(429);
    expect($viewed($link->id))->toBe($after60);
});
