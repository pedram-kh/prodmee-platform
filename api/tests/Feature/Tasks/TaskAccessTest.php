<?php

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
| CH-010 P1 = A, T7: a task on a project is seen by exactly the company's own people who see the
| project (directly, through a group, owners and admins); a task without a project by every owner,
| admin and member; never an external or a partner company's people (403 on every route).
*/

test('a project task is seen by who sees the project; a task without a project by every owner, admin and member', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $admin = memberOf($company, 'admin');
    $on = memberOf($company);
    $viaGroup = memberOf($company);
    $off = memberOf($company);
    $project = makeProject($company, ['title' => 'Ferry', 'people' => [$on]]);
    groupOnProject($project, makeGroup($company, 'Mexico', $viaGroup));
    makeTask($company, ['title' => 'On Ferry', 'project' => $project]);
    makeTask($company, ['title' => 'Company-wide']);

    foreach ([$owner, $admin, $on, $viaGroup] as $person) {
        expect(taskTitles($person, $company))->toBe(['Company-wide', 'On Ferry']);
    }
    expect(taskTitles($off, $company))->toBe(['Company-wide']);
});

test('a member off the project gets 404 on the task, its comments and every write', function () {
    $company = makeCompany();
    $off = memberOf($company);
    $task = makeTask($company, ['title' => 'Secret', 'project' => makeProject($company)]);
    $h = actingInCompany($off, $company);

    getJson("/api/v1/tasks/{$task->id}", $h)->assertNotFound();
    getJson("/api/v1/tasks/{$task->id}/comments", $h)->assertNotFound();
    patchJson("/api/v1/tasks/{$task->id}", ['title' => 'X'], $h)->assertNotFound();
    postJson("/api/v1/tasks/{$task->id}/status", ['from' => 'todo', 'to' => 'done'], $h)->assertNotFound();
    deleteJson("/api/v1/tasks/{$task->id}", [], $h)->assertNotFound();
});

test('T7: an external, even on the project, is refused every task route (403)', function () {
    $company = makeCompany();
    $external = memberOf($company, 'external');
    $project = makeProject($company, ['people' => [$external]]);
    $task = makeTask($company, ['project' => $project]);
    $h = actingInCompany($external, $company);

    getJson('/api/v1/tasks', $h)->assertForbidden();
    getJson('/api/v1/tasks/counts', $h)->assertForbidden();
    getJson("/api/v1/tasks/{$task->id}", $h)->assertForbidden();
    postJson('/api/v1/tasks', ['title' => 'X'], $h)->assertForbidden();
});

test('T7: a partner company\'s people never see the owner\'s tasks on a shared project', function () {
    $acme = makeCompany();
    $beta = makeCompany();
    $bea = memberOf($beta, 'owner');
    $project = makeProject($acme, ['title' => 'Shared']);
    makePartnership($project, $beta, 'edit', 'active', [$bea]);
    makeTask($acme, ['title' => 'Acme only', 'project' => $project]);

    expect(taskTitles($bea, $beta))->toBe([]);
});

test('another company\'s task is 404', function () {
    $acme = makeCompany();
    $beta = makeCompany();
    $task = makeTask($acme, ['title' => 'Acme']);

    getJson("/api/v1/tasks/{$task->id}", actingInCompany(memberOf($beta, 'owner'), $beta))->assertNotFound();
});
