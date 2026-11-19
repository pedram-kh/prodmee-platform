<?php

use App\Domain\Platform\Services\Files;
use App\Domain\Tenancy\Actions\CompanyLogo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

use function Pest\Laravel\freezeTime;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;

/*
| A client's showcase pages (P2-04, X6b, DA-T5, D-A1, D-A3, D-A4, QA8, QA10, C1): the exact keys, the
| live projects in order, a project page only for a project in the showcase, documents only when
| shared, the same 404 for every unavailable case, one view per showcase page.
*/

const SHOWCASE_KEYS = ['title', 'note', 'company', 'projects'];
const CARD_KEYS = ['id', 'title', 'format', 'genre', 'tagline', 'logline', 'cover'];

beforeEach(fn () => RateLimiter::clear('public-share-miss:127.0.0.1'));

test('D-A1: the showcase has exactly its keys; cards have exactly theirs; archived projects are left out', function () {
    $acme = makeCompany(['name' => 'Gullio Films']);
    $a = makeProject($acme, ['title' => 'Costa Norte', 'notes' => 'Secret notes', 'stage' => 'financing']);
    $b = makeProject($acme, ['title' => 'Faro']);
    $gone = makeProject($acme, ['title' => 'Gone']);
    [$showcase, $token] = makeShowcase($acme, [$b, $gone, $a], ['title' => 'Q4 slate', 'note' => 'For you']);
    inCompany($acme, fn () => $gone->delete());

    $r = getJson('/api/v1/public/showcase/'.$token)->assertOk();
    expect(array_keys((array) $r->json('data')))->toBe(SHOWCASE_KEYS)
        ->and(array_keys((array) $r->json('data.projects.0')))->toBe(CARD_KEYS)
        ->and(array_column((array) $r->json('data.projects'), 'title'))->toBe(['Faro', 'Costa Norte'])
        ->and($r->json('data.company'))->toBe(['name' => 'Gullio Films', 'logo' => null])
        ->and((string) $r->getContent())->not->toContain('Secret notes')
        ->and((string) $r->getContent())->not->toContain('financing')
        ->and($r->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow');
    expect(DB::table('showcases')->where('id', $showcase->id)->value('view_count'))->toBe(1);
});

test('a project page only for a live project in the showcase; exact keys; not a view', function () {
    $acme = makeCompany();
    $a = makeProject($acme, ['title' => 'Costa Norte']);
    $outside = makeProject($acme, ['title' => 'Outside']);
    $archived = makeProject($acme);
    [$showcase, $token] = makeShowcase($acme, [$a, $archived]);
    inCompany($acme, fn () => $archived->delete());

    $r = getJson("/api/v1/public/showcase/{$token}/projects/{$a->id}")->assertOk();
    expect(array_keys((array) $r->json('data')))->toBe(PUBLIC_PROJECT_KEYS)->and($r->json('data.title'))->toBe('Costa Norte');
    getJson("/api/v1/public/showcase/{$token}/projects/{$outside->id}")->assertNotFound()->assertJsonPath('error.code', 'link_unavailable');
    getJson("/api/v1/public/showcase/{$token}/projects/{$archived->id}")->assertNotFound();
    getJson("/api/v1/public/showcase/{$token}/projects/nonsense")->assertNotFound();
    expect(DB::table('showcases')->where('id', $showcase->id)->value('view_count'))->toBe(0);
});

test('C1, QA5: documents only when the showcase shares them; Pitch deck and Files of its projects only', function () {
    $acme = makeCompany();
    $a = makeProject($acme);
    $deck = projectDocument($a, 'pitch_deck');
    $budget = projectDocument($a, 'budget');
    $outside = makeProject($acme);
    $outsideDeck = projectDocument($outside, 'pitch_deck');
    [$showcase, $token] = makeShowcase($acme, [$a]);

    expect(getJson("/api/v1/public/showcase/{$token}/projects/{$a->id}")->json('data.documents'))->toBe([]);
    postJson("/api/v1/public/showcase/{$token}/documents/{$deck->id}/url")->assertNotFound();

    inCompany($acme, fn () => $showcase->forceFill(['share_documents' => true])->save());
    expect(array_column((array) getJson("/api/v1/public/showcase/{$token}/projects/{$a->id}")->json('data.documents'), 'id'))->toBe([$deck->id]);
    postJson("/api/v1/public/showcase/{$token}/documents/{$deck->id}/url")->assertOk();
    postJson("/api/v1/public/showcase/{$token}/documents/{$budget->id}/url")->assertNotFound();
    postJson("/api/v1/public/showcase/{$token}/documents/{$outsideDeck->id}/url")->assertNotFound();
    // A showcase token is not a share token, nor the other way round.
    postJson("/api/v1/public/share/{$token}/documents/{$deck->id}/url")->assertNotFound();
    postJson("/api/v1/public/other/{$token}/documents/{$deck->id}/url")->assertNotFound();
});

test('D-A4: expired, deleted, all projects archived, or a suspended company: the same 404', function () {
    $acme = makeCompany();
    [, $expired] = makeShowcase($acme, [makeProject($acme)], ['expires_at' => now()->subSecond()]);
    [$deleted, $deletedToken] = makeShowcase($acme, [makeProject($acme)]);
    inCompany($acme, fn () => $deleted->delete());
    $only = makeProject($acme);
    [, $empty] = makeShowcase($acme, [$only]);
    inCompany($acme, fn () => $only->delete());
    $other = makeCompany();
    [, $suspended] = makeShowcase($other, [makeProject($other)]);
    DB::table('companies')->where('id', $other->id)->update(['status' => 'suspended']);

    $bodies = [];
    foreach ([$expired, $deletedToken, $empty, $suspended, 'sc_'.str_repeat('z', 43)] as $token) {
        $bodies[] = getJson('/api/v1/public/showcase/'.$token)->assertNotFound()->json();
    }
    expect(array_unique(array_map('json_encode', $bodies)))->toHaveCount(1);
});

test('R3: the showcase\'s company block is exactly its name and its logo, with a logo as well', function () {
    freezeTime();
    $acme = makeCompany(['name' => 'Gullio Films']);
    $logo = withLogo($acme);
    [, $token] = makeShowcase($acme, [makeProject($acme)]);

    $r = getJson('/api/v1/public/showcase/'.$token)->assertOk();
    expect(array_keys((array) $r->json('data.company.logo')))->toBe(['sm', 'lg'])
        ->and($r->json('data.company'))->toBe([
            'name' => 'Gullio Films',
            'logo' => CompanyLogo::urlsOf(app(Files::class), $acme->id, $logo->id)?->toArray(),
        ])
        ->and(jsonString($r, 'data.company.logo.sm'))->toContain('company-files/'.$acme->id.'/'.$logo->id.'/sm.webp');
});

test('R2: an unavailable showcase project page and both kinds of 429 count no view', function () {
    $viewed = fn (string $id) => (array) DB::table('showcases')->where('id', $id)->first(['view_count', 'last_viewed_at']);
    $acme = makeCompany();
    $project = makeProject($acme);
    $outside = makeProject($acme);
    [$showcase, $token] = makeShowcase($acme, [$project]);
    getJson('/api/v1/public/showcase/'.$token)->assertOk();
    $once = $viewed($showcase->id);
    expect($once['view_count'])->toBe(1)->and($once['last_viewed_at'])->not->toBeNull();

    // A project page, shown or unavailable, is never a view.
    travel(1)->seconds();
    getJson("/api/v1/public/showcase/{$token}/projects/{$project->id}")->assertOk();
    getJson("/api/v1/public/showcase/{$token}/projects/{$outside->id}")->assertNotFound();
    expect($viewed($showcase->id))->toBe($once);

    // The miss limiter's 429 (the unavailable project page above was one miss; start again at 0).
    RateLimiter::clear('public-share-miss:127.0.0.1');
    for ($i = 0; $i < 20; $i++) {
        getJson('/api/v1/public/showcase/sc_'.str_repeat('m', 43))->assertNotFound();
    }
    getJson('/api/v1/public/showcase/'.$token)->assertStatus(429);
    expect($viewed($showcase->id))->toBe($once);

    // The per-minute limiter's 429 (the 61st request from one address in a minute): a new minute,
    // then 60 project pages.
    RateLimiter::clear('public-share-miss:127.0.0.1');
    travel(61)->seconds();
    for ($i = 0; $i < 60; $i++) {
        getJson("/api/v1/public/showcase/{$token}/projects/{$project->id}")->assertOk();
    }
    getJson('/api/v1/public/showcase/'.$token)->assertStatus(429);
    expect($viewed($showcase->id))->toBe($once);

    // Its only project archived (a new minute): the showcase is unavailable, and not counted.
    travel(61)->seconds();
    inCompany($acme, fn () => $project->delete());
    getJson('/api/v1/public/showcase/'.$token)->assertNotFound();
    expect($viewed($showcase->id))->toBe($once);
});
