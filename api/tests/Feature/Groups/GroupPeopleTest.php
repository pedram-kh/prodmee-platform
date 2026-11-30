<?php

use App\Domain\Slate\Services\GreenlightProjects;

use function Pest\Laravel\getJson;

/*
| CH-008, G3 and P7: the people on a project list everyone once, those on it through a group marked
| `via`; the People filter finds a project by someone on it through a group; Greenlight's recipients
| include the group's people.
*/

test('everyone once: direct, through a group, or both ("also via")', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $mia = memberOf($company, 'member', ['name' => 'Mia']);
    $leo = memberOf($company, 'member', ['name' => 'Leo']);
    $project = makeProject($company, ['title' => 'Ferry', 'people' => [$leo]]);
    groupOnProject($project, makeGroup($company, 'Mexico', $mia, $leo));
    groupOnProject($project, makeGroup($company, 'Andes', $mia));

    $people = getJson("/api/v1/projects/{$project->id}/people", actingInCompany($owner, $company))->assertOk()->collect('data')->keyBy('id')->all();

    expect($people)->toHaveCount(2)
        ->and(data_get($people, "{$leo->id}.direct"))->toBeTrue()
        ->and(data_get($people, "{$leo->id}.via"))->toBe(['Mexico'])
        ->and(data_get($people, "{$mia->id}.direct"))->toBeFalse()
        ->and(data_get($people, "{$mia->id}.via"))->toBe(['Andes', 'Mexico']);
});

test('the People filter finds a project by someone on it through a group', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $mia = memberOf($company);
    $project = makeProject($company, ['title' => 'Ferry']);
    makeProject($company, ['title' => 'Other']);
    groupOnProject($project, makeGroup($company, 'Mexico', $mia));

    $titles = getJson('/api/v1/projects?filter[people][]='.$mia->id, actingInCompany($owner, $company))->assertOk()->collect('data')->pluck('title')->all();
    expect($titles)->toBe(['Ferry']);
});

test('Greenlight\'s recipients include the people a group brings (live groups only)', function () {
    $company = makeCompany();
    $mia = memberOf($company);
    $leo = memberOf($company);
    $project = makeProject($company, ['title' => 'Ferry', 'people' => [$leo]]);
    groupOnProject($project, makeGroup($company, 'Mexico', $mia));
    $gone = makeGroup($company, 'Gone', memberOf($company));
    groupOnProject($project, $gone);
    inCompany($company, fn () => $gone->delete());

    $ids = inCompany($company, fn () => app(GreenlightProjects::class)->peopleIds($project->id));
    expect($ids)->toEqualCanonicalizing([$leo->id, $mia->id]);
});
