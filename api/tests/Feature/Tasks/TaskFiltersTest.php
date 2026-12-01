<?php

use App\Domain\Identity\Models\User;
use Illuminate\Support\Carbon;

use function Pest\Laravel\getJson;

/*
| CH-010 T3a, T3d, P3: "My tasks", person, project, group, overdue (in the person's time zone), "due
| within" (Home's block) and the badge's counts.
*/

test('filters: me, a person, a project, a group', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $mia = memberOf($company);
    $leo = memberOf($company);
    $project = makeProject($company, ['people' => [$mia, $leo]]);
    makeTask($company, ['title' => 'Owner own', 'assignee' => $owner]);
    makeTask($company, ['title' => 'Mia on project', 'assignee' => $mia, 'project' => $project]);
    makeTask($company, ['title' => 'Leo loose', 'assignee' => $leo]);
    $mexico = makeGroup($company, 'Mexico', $leo);

    expect(taskTitles($owner, $company, '?filter[assignee]=me'))->toBe(['Owner own'])
        ->and(taskTitles($owner, $company, "?filter[assignee]={$mia->id}"))->toBe(['Mia on project'])
        ->and(taskTitles($owner, $company, "?filter[project]={$project->id}"))->toBe(['Mia on project'])
        ->and(taskTitles($owner, $company, "?filter[group]={$mexico->id}"))->toBe(['Leo loose']);
});

test('overdue is read in the person\'s own time zone; done is never overdue', function () {
    // 2027-03-10 03:00 UTC: still 2027-03-09 in Mexico City (UTC−6), already the 10th in Madrid.
    Carbon::setTestNow('2027-03-10 03:00:00');
    $company = makeCompany();
    $madrid = memberOf($company, 'owner', ['time_zone' => 'Europe/Madrid']);
    $mexico = memberOf($company, 'owner', ['time_zone' => 'America/Mexico_City']);
    makeTask($company, ['title' => 'Due the 9th', 'due_on' => '2027-03-09']);
    makeTask($company, ['title' => 'Done', 'due_on' => '2027-03-01', 'status' => 'done']);

    expect(taskTitles($madrid, $company, '?filter[overdue]=true'))->toBe(['Due the 9th'])
        ->and(taskTitles($mexico, $company, '?filter[overdue]=true'))->toBe([]);
    Carbon::setTestNow();
});

test('Home\'s block: my open tasks due within seven days (overdue included), none done', function () {
    Carbon::setTestNow('2027-03-10 12:00:00');
    $company = makeCompany();
    $mia = memberOf($company, 'member', ['time_zone' => 'Europe/Madrid']);
    makeTask($company, ['title' => 'Late', 'assignee' => $mia, 'due_on' => '2027-03-08']);
    makeTask($company, ['title' => 'Friday', 'assignee' => $mia, 'due_on' => '2027-03-12']);
    makeTask($company, ['title' => 'Later', 'assignee' => $mia, 'due_on' => '2027-03-30']);
    makeTask($company, ['title' => 'Done', 'assignee' => $mia, 'due_on' => '2027-03-11', 'status' => 'done']);

    expect(taskTitles($mia, $company, '?filter[assignee]=me&filter[open]=true&filter[dueWithin]=7'))->toBe(['Friday', 'Late']);
    Carbon::setTestNow();
});

test('the badge: my open tasks and how many are overdue', function () {
    Carbon::setTestNow('2027-03-10 12:00:00');
    $company = makeCompany();
    $mia = memberOf($company);
    makeTask($company, ['assignee' => $mia, 'due_on' => '2027-03-01']);
    makeTask($company, ['assignee' => $mia]);
    makeTask($company, ['assignee' => $mia, 'status' => 'done']);
    makeTask($company, ['assignee' => memberOf($company)]);

    getJson('/api/v1/tasks/counts', actingInCompany($mia, $company))->assertOk()->assertExactJson(['data' => ['open' => 2, 'overdue' => 1]]);
    Carbon::setTestNow();
});

test('the time zone is set on the account; an unknown zone is refused', function () {
    $user = User::factory()->create();
    $h = signedInHeaders($user);

    Pest\Laravel\patchJson('/api/v1/me', ['timeZone' => 'America/Mexico_City'], $h)->assertOk()->assertJsonPath('data.timeZone', 'America/Mexico_City');
    Pest\Laravel\patchJson('/api/v1/me', ['timeZone' => 'Mars/Olympus'], $h)->assertUnprocessable();
    Pest\Laravel\patchJson('/api/v1/me', ['timeZone' => null], $h)->assertOk()->assertJsonPath('data.timeZone', null);
});
