<?php

use function Pest\Laravel\getJson;

/*
| The Greenlight page (P9 = A): the pipelines the person may view, "waiting for your vote" first, then
| the most recently changed; the project's title, format and genre only (C1); filters by stage and
| status. Externals and partners: 403.
*/

test('a member sees the pipelines of projects they are on, those they approve, and every one while on the committee', function () {
    $company = makeCompany();
    $member = memberOf($company);
    $mine = makeProject($company, ['title' => 'Mine', 'people' => [$member]]);
    $approve = makeProject($company, ['title' => 'Approve']);
    $hidden = makeProject($company, ['title' => 'Hidden']);
    pipelineAt($mine, 'ready');
    pipelineAt($approve, 'initial', approvers: ['initial' => [$member]]);
    pipelineAt($hidden, 'committee');
    $h = actingInCompany($member, $company);

    $rows = jsonRows(getJson('/api/v1/greenlight', $h)->assertOk(), 'data');
    expect(array_column($rows, 'title'))->toBe(['Approve', 'Mine'])
        ->and($rows[0])->toMatchArray(['waitingForMe' => true, 'openProject' => false, 'stage' => 'initial'])
        ->and($rows[1])->toMatchArray(['waitingForMe' => false, 'openProject' => true])
        ->and(array_keys($rows[0]))->toBe(['projectId', 'title', 'format', 'genre', 'archived', 'stage', 'status', 'round', 'devLoops', 'waitingForMe', 'openProject', 'updatedAt']);

    seat($company, $member);
    expect(array_column(jsonRows(getJson('/api/v1/greenlight', $h)->assertOk(), 'data'), 'title'))->toBe(['Hidden', 'Approve', 'Mine']);
    expect(array_column(jsonRows(getJson('/api/v1/greenlight?stage=ready', $h)->assertOk(), 'data'), 'title'))->toBe(['Mine']);
    getJson('/api/v1/greenlight?status=nope', $h)->assertStatus(422);
});

test('an owner sees every pipeline; an external is refused', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $external = memberOf($company, 'external');
    $project = makeProject($company, ['people' => [$external]]);
    pipelineAt($project, 'submission');

    expect(getJson('/api/v1/greenlight', actingInCompany($owner, $company))->assertOk()->json('data'))->toHaveCount(1);
    getJson('/api/v1/greenlight', actingInCompany($external, $company))->assertForbidden();
});
