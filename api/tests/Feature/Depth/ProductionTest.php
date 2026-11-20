<?php

use App\Domain\Identity\Models\User;
use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Slate\Models\Project;
use App\Domain\Tenancy\Models\Company;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\travel;

/*
| Production documents (P2-05 B-S5; QB4 = B, QB5 = C, DB-4): dailies a dated list (newest first, up
| to 200), shooting plans with one current (pinned, else newest; one pin per project), removal by the
| owner company's owners and admins only. Externals read both.
*/

/** @param  array<string, string>  $headers */
function productionDoc(Project $project, array $headers, string $collection, string $name): string
{
    uploadTo($project, $headers, $collection, pdfBytes(), 'application/pdf', $name)->assertStatus(202);
    travel(1)->seconds();

    $list = getJson("/api/v1/projects/{$project->id}/documents?section=production", $headers);
    $index = array_search($collection, jsonStrings($list, 'data.*.collection'), true);

    return jsonString($list, "data.{$index}.id");
}

/** @return array<mixed> */
function productionList(Project $project, Company $company, User $user, string $field): array
{
    return (array) getJson("/api/v1/projects/{$project->id}/documents?section=production", actingInCompany($user, $company))->json("data.*.{$field}");
}

test('QB4 = B: dailies newest first; the newest shooting plan is current until one is pinned; externals read both', function () {
    $w = depthWorld();
    $d1 = productionDoc($w['project'], ($w['as'])('owner'), 'dailies', 'Day 1.pdf');
    $d2 = productionDoc($w['project'], ($w['as'])('owner'), 'dailies', 'Day 2.pdf');
    $p1 = productionDoc($w['project'], ($w['as'])('owner'), 'shooting_plans', 'Plan v1.pdf');
    $p2 = productionDoc($w['project'], ($w['as'])('owner'), 'shooting_plans', 'Plan v2.pdf');

    $docs = getJson("/api/v1/projects/{$w['project']->id}/documents?section=production", ($w['as'])('external'))->assertOk();
    expect($docs->json('meta.collections.*.key'))->toBe(['dailies', 'shooting_plans'])
        ->and($docs->json('data.*.id'))->toBe([$d2, $d1, $p2, $p1])
        ->and($docs->json('data.*.current'))->toBe([false, false, true, false])
        ->and($docs->json('meta.collections.0.limit'))->toBe(200);

    patchJson("/api/v1/projects/{$w['project']->id}/documents/{$p1}", ['pinned' => true], ($w['as'])('member'))->assertNoContent();
    expect(productionList($w['project'], $w['acme'], $w['owner'], 'current'))->toBe([false, false, false, true])
        ->and(productionList($w['project'], $w['acme'], $w['owner'], 'pinned'))->toBe([false, false, false, true]);

    // A second pin replaces the first; unpinning makes the newest current again.
    patchJson("/api/v1/projects/{$w['project']->id}/documents/{$p2}", ['pinned' => true], ($w['as'])('member'))->assertNoContent();
    expect(productionList($w['project'], $w['acme'], $w['owner'], 'pinned'))->toBe([false, false, true, false]);
    patchJson("/api/v1/projects/{$w['project']->id}/documents/{$p2}", ['pinned' => false], ($w['as'])('member'))->assertNoContent();
    expect(productionList($w['project'], $w['acme'], $w['owner'], 'current'))->toBe([false, false, true, false])
        ->and(productionList($w['project'], $w['acme'], $w['owner'], 'pinned'))->toBe([false, false, false, false]);

    patchJson("/api/v1/projects/{$w['project']->id}/documents/{$d1}", ['pinned' => true], ($w['as'])('member'))->assertStatus(422);
    patchJson("/api/v1/projects/{$w['project']->id}/documents/{$p1}", ['pinned' => true], ($w['as'])('external'))->assertForbidden();
    patchJson("/api/v1/projects/{$w['project']->id}/documents/{$p1}", ['pinned' => true], ($w['as'])('reader'))->assertForbidden();
    patchJson("/api/v1/projects/{$w['project']->id}/documents/{$p1}", ['pinned' => true], ($w['as'])('editor'))->assertNoContent();

    $events = inCompany($w['acme'], fn () => CompanyActivity::query()->where('event', 'project.document_pinned')->orderBy('created_at')->orderBy('id')->get());
    expect($events->pluck('properties.pinned')->all())->toBe([true, true, false, true]);
});

test('QB5 = C: production documents are removed by the owner company\'s owners and admins only; other documents as before', function () {
    $w = depthWorld();
    $daily = productionDoc($w['project'], ($w['as'])('editor'), 'dailies', 'Day 1.pdf');
    $url = "/api/v1/projects/{$w['project']->id}/documents/{$daily}";

    expect(getJson("/api/v1/projects/{$w['project']->id}/documents?section=production", ($w['as'])('member'))->json('data.0.can'))->toBe(['manage' => true, 'remove' => false, 'transcribe' => true])
        ->and(getJson("/api/v1/projects/{$w['project']->id}/documents?section=production", ($w['as'])('owner'))->json('data.0.can'))->toBe(['manage' => true, 'remove' => true, 'transcribe' => true]);
    deleteJson($url, [], ($w['as'])('member'))->assertForbidden();
    // Even the partner whose people added it.
    deleteJson($url, [], ($w['as'])('editor'))->assertForbidden();
    deleteJson($url, [], ($w['as'])('owner'))->assertNoContent();

    // A pre-production document: a member still removes it (the P2-03 rule).
    uploadTo($w['project'], ($w['as'])('member'), 'prepro_schedule', pdfBytes(), 'application/pdf', 'Schedule.pdf')->assertStatus(202);
    $prepro = jsonString(getJson("/api/v1/projects/{$w['project']->id}/documents?section=prepro", ($w['as'])('member')), 'data.0.id');
    deleteJson("/api/v1/projects/{$w['project']->id}/documents/{$prepro}", [], ($w['as'])('member'))->assertNoContent();
});

test('dailies have their own limit (200 by default)', function () {
    config(['prodmee.slate.documents.limits.dailies' => 2]);
    $w = depthWorld();
    productionDoc($w['project'], ($w['as'])('owner'), 'dailies', 'Day 1.pdf');
    productionDoc($w['project'], ($w['as'])('owner'), 'dailies', 'Day 2.pdf');
    uploadTo($w['project'], ($w['as'])('owner'), 'dailies', pdfBytes(), 'application/pdf', 'Day 3.pdf')->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['collection']]]);
    // Shooting plans keep the default.
    uploadTo($w['project'], ($w['as'])('owner'), 'shooting_plans', pdfBytes(), 'application/pdf', 'Plan.pdf')->assertStatus(202);
});
