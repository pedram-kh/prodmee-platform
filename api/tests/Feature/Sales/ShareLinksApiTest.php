<?php

use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\ProjectShareLink;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
| A project's share link, owner side (P2-04, QA4, QA7, QA9, C1, DA-T1, DA-T3, DA-T13): who may share,
| one live link per project, documents off by default, regenerate and revoke stop the old URL, and
| the token is never in activity.
*/

/** @return array{acme: Company, owner: User, admin: User, member: User, outsider: User, external: User, project: Project} */
function shareSetup(): array
{
    $acme = makeCompany();
    $owner = memberOf($acme, 'owner');
    $admin = memberOf($acme, 'admin');
    $member = memberOf($acme, 'member');
    $outsider = memberOf($acme, 'member');
    $external = memberOf($acme, 'external');
    $project = makeProject($acme, ['title' => 'Costa Norte', 'people' => [$member, $external]]);

    return compact('acme', 'owner', 'admin', 'member', 'outsider', 'external', 'project');
}

function shareUrl(Project $project, string $suffix = ''): string
{
    return "/api/v1/projects/{$project->id}/share-link".$suffix;
}

/** The token at the end of a share URL. */
function tokenOf(string $url): string
{
    return substr($url, strrpos($url, '/') + 1);
}

test('QA4: owners, admins and members on the project share; a member not on it 404s; an external 403s', function () {
    $s = shareSetup();
    foreach (['owner', 'admin', 'member'] as $who) {
        app('auth')->forgetGuards();
        postJson(shareUrl($s['project']), [], actingInCompany($s[$who], $s['acme']))->assertSuccessful();
    }
    app('auth')->forgetGuards();
    postJson(shareUrl($s['project']), [], actingInCompany($s['outsider'], $s['acme']))->assertNotFound();
    app('auth')->forgetGuards();
    postJson(shareUrl($s['project']), [], actingInCompany($s['external'], $s['acme']))->assertForbidden();
    app('auth')->forgetGuards();
    getJson(shareUrl($s['project']), actingInCompany($s['external'], $s['acme']))->assertForbidden();

    expect(ProjectShareLink::query()->withoutGlobalScopes()->count())->toBe(1);
});

test('D-A6: a partner company, read or edit, cannot see or make a share link', function () {
    $s = shareSetup();
    foreach (['read', 'edit'] as $access) {
        $partner = makeCompany();
        $person = memberOf($partner, 'owner');
        makePartnership($s['project'], $partner, $access, 'active', [$person]);
        app('auth')->forgetGuards();
        postJson(shareUrl($s['project']), [], actingInCompany($person, $partner))->assertForbidden();
        app('auth')->forgetGuards();
        getJson(shareUrl($s['project']), actingInCompany($person, $partner))->assertForbidden();
    }
    expect(ProjectShareLink::query()->withoutGlobalScopes()->count())->toBe(0);
});

test('C1: a new link shares no documents unless asked; creating again returns the live link (DA-T3)', function () {
    $s = shareSetup();
    $h = actingInCompany($s['owner'], $s['acme']);

    $first = postJson(shareUrl($s['project']), [], $h)->assertCreated();
    expect($first->json('data.shareDocuments'))->toBeFalse()
        ->and($first->json('data.expiresAt'))->toBeNull()
        ->and($first->json('data.viewCount'))->toBe(0)
        ->and(jsonString($first, 'data.url'))->toStartWith(webUrl().'/share/shr_');
    expect(array_keys((array) $first->json('data')))->toBe(['url', 'shareDocuments', 'expiresAt', 'viewCount', 'lastViewedAt', 'createdAt']);

    app('auth')->forgetGuards();
    $again = postJson(shareUrl($s['project']), ['shareDocuments' => true], $h)->assertOk();
    expect($again->json('data.url'))->toBe($first->json('data.url'))
        ->and($again->json('data.shareDocuments'))->toBeFalse()
        ->and(DB::table('project_share_links')->value('share_documents'))->toBeFalse();
});

test('QA7, QA9: the switch and the expiry change; a past expiry is refused; null clears it', function () {
    $s = shareSetup();
    $h = actingInCompany($s['member'], $s['acme']);
    postJson(shareUrl($s['project']), [], $h)->assertCreated();

    $at = now()->addDays(3)->startOfSecond();
    app('auth')->forgetGuards();
    patchJson(shareUrl($s['project']), ['shareDocuments' => true, 'expiresAt' => $at->toIso8601String()], $h)->assertOk()
        ->assertJsonPath('data.shareDocuments', true)->assertJsonPath('data.expiresAt', $at->toIso8601ZuluString());
    app('auth')->forgetGuards();
    patchJson(shareUrl($s['project']), ['expiresAt' => now()->subMinute()->toIso8601String()], $h)->assertStatus(422)->assertJsonPath('error.code', 'validation_failed')->assertJsonStructure(['error' => ['fields' => ['expiresAt']]]);
    app('auth')->forgetGuards();
    patchJson(shareUrl($s['project']), ['expiresAt' => null], $h)->assertOk()->assertJsonPath('data.expiresAt', null)->assertJsonPath('data.shareDocuments', true);

    $changes = CompanyActivity::query()->withoutGlobalScopes()->where('event', 'project.share_link_changed')->orderBy('id')->pluck('properties')->all();
    expect($changes)->toBe([['fields' => ['share_documents', 'expires_at']], ['fields' => ['expires_at']]]);
});

test('regenerate gives a new URL with the same settings, the old stops; revoke stops it; both 404 without a live link', function () {
    $s = shareSetup();
    $h = actingInCompany($s['owner'], $s['acme']);
    $old = jsonString(postJson(shareUrl($s['project']), ['shareDocuments' => true], $h)->assertCreated(), 'data.url');

    app('auth')->forgetGuards();
    $new = postJson(shareUrl($s['project'], '/regenerate'), [], $h)->assertOk();
    expect(jsonString($new, 'data.url'))->not->toBe($old)
        ->and($new->json('data.shareDocuments'))->toBeTrue();
    getJson('/api/v1/public/share/'.tokenOf($old))->assertNotFound()->assertJsonPath('error.code', 'link_unavailable');
    getJson('/api/v1/public/share/'.tokenOf(jsonString($new, 'data.url')))->assertOk();

    app('auth')->forgetGuards();
    deleteJson(shareUrl($s['project']), [], $h)->assertNoContent();
    getJson('/api/v1/public/share/'.tokenOf(jsonString($new, 'data.url')))->assertNotFound();
    foreach ([fn () => getJson(shareUrl($s['project']), $h), fn () => postJson(shareUrl($s['project'], '/regenerate'), [], $h), fn () => deleteJson(shareUrl($s['project']), [], $h)] as $call) {
        app('auth')->forgetGuards();
        $call()->assertNotFound();
    }
    // Revoked or replaced, never deleted (C2): both rows remain.
    expect(DB::table('project_share_links')->count())->toBe(2)
        ->and(DB::table('project_share_links')->whereNull('revoked_at')->count())->toBe(0);
});

test('an archived project cannot be shared again (409); its link can still be revoked', function () {
    $s = shareSetup();
    $h = actingInCompany($s['owner'], $s['acme']);
    postJson(shareUrl($s['project']), [], $h)->assertCreated();
    inCompany($s['acme'], fn () => $s['project']->delete());

    app('auth')->forgetGuards();
    postJson(shareUrl($s['project'], '/regenerate'), [], $h)->assertConflict()->assertJsonPath('error.code', 'project_archived');
    app('auth')->forgetGuards();
    deleteJson(shareUrl($s['project']), [], $h)->assertNoContent();
    app('auth')->forgetGuards();
    postJson(shareUrl($s['project']), [], $h)->assertConflict();
});

test('DA-T13: created, regenerated and revoked are activity; the token is never in it', function () {
    $s = shareSetup();
    $h = actingInCompany($s['owner'], $s['acme']);
    $url = jsonString(postJson(shareUrl($s['project']), [], $h), 'data.url');
    app('auth')->forgetGuards();
    $url2 = jsonString(postJson(shareUrl($s['project'], '/regenerate'), [], $h), 'data.url');
    app('auth')->forgetGuards();
    deleteJson(shareUrl($s['project']), [], $h);

    $rows = CompanyActivity::query()->withoutGlobalScopes()->where('subject_id', $s['project']->id)->orderBy('id')->get();
    expect($rows->pluck('event')->all())->toBe(['project.share_link_created', 'project.share_link_regenerated', 'project.share_link_revoked'])
        ->and(json_encode($rows->toArray()))->not->toContain(substr(tokenOf($url), 4))
        ->and(json_encode($rows->toArray()))->not->toContain(substr(tokenOf($url2), 4));
});

function webUrl(): string
{
    $url = config('app.web_url');

    return is_string($url) ? $url : '';
}
