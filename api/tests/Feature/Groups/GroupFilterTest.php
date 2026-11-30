<?php

use function Pest\Laravel\getJson;

/*
| CH-008, G4: the board and list filter by group: the projects a live group is on. P6: owners and
| admins may use any group of the company; a member only the groups they are in; another company's
| group, a removed one, or someone else's group for a member: 422.
*/

test('filter[group] lists the projects the group is on', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $mexico = makeGroup($company, 'Mexico');
    groupOnProject(makeProject($company, ['title' => 'Ferry']), $mexico);
    makeProject($company, ['title' => 'Other']);

    $titles = getJson("/api/v1/projects?filter[group]={$mexico->id}", actingInCompany($owner, $company))->assertOk()->collect('data')->pluck('title')->all();
    expect($titles)->toBe(['Ferry']);
});

test('P6: a member filters by their own groups only; a removed or foreign group is refused', function () {
    $company = makeCompany();
    $other = makeCompany();
    $mia = memberOf($company);
    $mine = makeGroup($company, 'Mexico', $mia);
    $notMine = makeGroup($company, 'Spain');
    $removed = makeGroup($company, 'Gone', $mia);
    inCompany($company, fn () => $removed->delete());
    $foreign = makeGroup($other, 'Norte');
    $headers = actingInCompany($mia, $company);

    getJson("/api/v1/projects?filter[group]={$mine->id}", $headers)->assertOk();
    foreach ([$notMine, $removed, $foreign] as $group) {
        getJson("/api/v1/projects?filter[group]={$group->id}", $headers)->assertUnprocessable()->assertJsonValidationErrors('filter.group', 'error.fields');
    }
    app('auth')->forgetGuards();
    getJson("/api/v1/projects?filter[group]={$notMine->id}", actingInCompany(memberOf($company, 'admin'), $company))->assertOk();
});
