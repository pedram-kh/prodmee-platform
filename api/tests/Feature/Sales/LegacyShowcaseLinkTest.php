<?php

use App\Domain\Platform\Services\LegacyIds;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ShowcaseProject;
use Illuminate\Support\Facades\RateLimiter;

use function Pest\Laravel\getJson;

/*
| LEGACY-01 M5 (ruling Q13): an old showcase link /s/<token>/<old integer id> finds its project through
| legacy_id_map, in the showcase's own company, and then passes the same check as any id. Every miss
| is the one 404 every unknown link gives, so the difference cannot be used to probe ids.
*/

beforeEach(fn () => RateLimiter::clear('public-share-miss:127.0.0.1'));

/** @return array{0: string, 1: Project} the token and the project in the showcase */
function legacyShowcase(): array
{
    $acme = makeCompany();
    $in = makeProject($acme, ['title' => 'Costa Norte']);
    $out = makeProject($acme, ['title' => 'Outside']);
    $removed = makeProject($acme, ['title' => 'Removed']);
    [$showcase, $token] = makeShowcase($acme, [$in, $removed]);
    inCompany($acme, function () use ($in, $out, $removed, $showcase) {
        $ids = app(LegacyIds::class);
        $ids->record('projects', '42', 'projects', $in->id, 'test');
        $ids->record('projects', '43', 'projects', $out->id, 'test');
        $ids->record('projects', '44', 'projects', $removed->id, 'test');
        ShowcaseProject::query()->where('showcase_id', $showcase->id)->where('project_id', $removed->id)->delete();
    });

    return [$token, $in];
}

function missBody(string $token, string $id): string
{
    return (string) getJson("/api/v1/public/showcase/{$token}/projects/{$id}")->assertNotFound()->assertJsonPath('error.code', 'link_unavailable')->getContent();
}

test('a known old id opens its project, as its new id does', function () {
    [$token, $in] = legacyShowcase();

    expect(getJson("/api/v1/public/showcase/{$token}/projects/42")->assertOk()->json('data.title'))->toBe('Costa Norte')
        ->and(getJson("/api/v1/public/showcase/{$token}/projects/{$in->id}")->assertOk()->json('data.title'))->toBe('Costa Norte');
});

test('an unknown old id, an id of a project not in the showcase and a project it no longer holds give the same 404 as any unknown link', function () {
    [$token] = legacyShowcase();
    $nonsense = missBody($token, 'nonsense');

    foreach (['999', '43', '44', '0', '042', '12345678901'] as $id) {
        expect(missBody($token, $id))->toBe($nonsense);
    }
});

test('an old id mapped in another company never opens through this showcase', function () {
    [$token] = legacyShowcase();
    $other = makeCompany();
    $theirs = makeProject($other, ['title' => 'Theirs']);
    inCompany($other, fn () => app(LegacyIds::class)->record('projects', '77', 'projects', $theirs->id, 'test'));

    expect(missBody($token, '77'))->toBe(missBody($token, 'nonsense'));
});
