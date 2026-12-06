<?php

use App\Domain\Platform\Models\Notification;
use App\Domain\Slate\Models\TaskAssignee;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
| CH-011 X3 (Pedram 2026-12-06): a task has one or more people. Each sees it under "My tasks", in the
| menu's count, on Home and on the calendar's due-date layer, and gets the notices. The rules stay per
| person: K2 (only someone who sees the project; losing access is shown for that person and tells the
| creator once per person), who may edit (any assignee, the creator, owners, admins), the person
| filter, and "due tomorrow" once per person and task.
*/

test('several people: each sees the task under My tasks, in the count, on Home and on the calendar layer', function () {
    Carbon::setTestNow('2027-03-10 12:00:00');
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $mia = memberOf($company);
    $leo = memberOf($company);
    $ana = memberOf($company);
    $h = actingInCompany($owner, $company);

    $id = jsonString(postJson('/api/v1/tasks', ['title' => 'Cut', 'dueOn' => '2027-03-12', 'assigneeIds' => [$mia->id, $leo->id]], $h)->assertCreated()
        ->assertJsonPath('data.assignees.*.id', [$mia->id, $leo->id])
        ->assertJsonPath('data.assignees.0.hasAccess', true), 'data.id');

    foreach ([$mia, $leo] as $person) {
        expect(taskTitles($person, $company, '?filter[assignee]=me'))->toBe(['Cut']);
        app('auth')->forgetGuards();
        getJson('/api/v1/tasks/counts', actingInCompany($person, $company))->assertJsonPath('data.open', 1);
        expect(taskTitles($person, $company, '?filter[assignee]=me&filter[open]=true&filter[dueWithin]=7'))->toBe(['Cut']);
        app('auth')->forgetGuards();
        expect(getJson('/api/v1/events?from=2027-03-01&to=2027-03-31&withTasks=true&filter[mine]=true', actingInCompany($person, $company))->json('tasks.*.id'))->toBe([$id]);
    }
    expect(taskTitles($ana, $company, '?filter[assignee]=me'))->toBe([])
        ->and(taskTitles($owner, $company, "?filter[assignee]={$leo->id}"))->toBe(['Cut']);
    Carbon::setTestNow();
});

test('notices: each newly added person is told once (never the actor); a comment tells every assignee and the creator but the commenter', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $mia = memberOf($company);
    $leo = memberOf($company);
    $ana = memberOf($company);
    $h = actingInCompany($owner, $company);

    $id = jsonString(postJson('/api/v1/tasks', ['title' => 'Cut', 'assigneeIds' => [$owner->id, $mia->id]], $h), 'data.id');
    patchJson("/api/v1/tasks/{$id}", ['assigneeIds' => [$mia->id, $leo->id]], $h)->assertOk()
        ->assertJsonPath('data.assignees.*.id', [$mia->id, $leo->id]);
    app('auth')->forgetGuards();
    postJson("/api/v1/tasks/{$id}/comments", ['body' => 'Done?'], actingInCompany($mia, $company))->assertCreated();

    expect(noticesOf($owner->id))->toBe(['task_commented'])
        ->and(noticesOf($mia->id))->toBe(['task_assigned'])
        ->and(noticesOf($leo->id))->toBe(['task_assigned', 'task_commented'])
        ->and(noticesOf($ana->id))->toBe([]);
});

test('who may edit: any assignee, the creator, owners and admins; another member may not; leaving assigneeIds out keeps them', function () {
    $company = makeCompany();
    $creator = memberOf($company);
    $mia = memberOf($company);
    $leo = memberOf($company);
    $other = memberOf($company);
    $task = makeTask($company, ['title' => 'Cut', 'creator' => $creator, 'assignees' => [$mia, $leo]]);

    foreach ([$mia, $leo, $creator, memberOf($company, 'admin')] as $person) {
        app('auth')->forgetGuards();
        patchJson("/api/v1/tasks/{$task->id}", ['title' => 'Cut '.$person->name], actingInCompany($person, $company))->assertOk()
            ->assertJsonPath('data.assignees.*.id', [$mia->id, $leo->id]);
    }
    app('auth')->forgetGuards();
    patchJson("/api/v1/tasks/{$task->id}", ['title' => 'X'], actingInCompany($other, $company))->assertForbidden();
});

test('K2 per person: everyone must see the project; one who loses access is marked alone, the creator told once for them', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $mia = memberOf($company);
    $leo = memberOf($company);
    $off = memberOf($company);
    $project = makeProject($company, ['title' => 'Ferry', 'people' => [$mia, $leo]]);
    $h = actingInCompany($owner, $company);

    postJson('/api/v1/tasks', ['title' => 'B', 'projectId' => $project->id, 'assigneeIds' => [$mia->id, $off->id]], $h)
        ->assertUnprocessable()->assertJsonValidationErrors('assigneeIds.1', 'error.fields');
    $id = jsonString(postJson('/api/v1/tasks', ['title' => 'Cut', 'projectId' => $project->id, 'assigneeIds' => [$mia->id, $leo->id]], $h), 'data.id');

    deleteJson("/api/v1/projects/{$project->id}/people/{$leo->id}", [], $h)->assertOk();

    expect(taskTitles($leo, $company))->toBe([])
        ->and(taskTitles($mia, $company))->toBe(['Cut']);
    app('auth')->forgetGuards();
    $seen = getJson("/api/v1/tasks/{$id}", actingInCompany($owner, $company))->assertOk();
    expect($seen->json('data.assignees.*.hasAccess'))->toBe([true, false]);
    expect(Notification::query()->where('user_id', $owner->id)->where('type', 'task_assignee_lost_access')->count())->toBe(1);

    // Mia then loses access too: told once more, for her.
    app('auth')->forgetGuards();
    deleteJson("/api/v1/projects/{$project->id}/people/{$mia->id}", [], actingInCompany($owner, $company))->assertOk();
    expect(Notification::query()->where('user_id', $owner->id)->where('type', 'task_assignee_lost_access')->count())->toBe(2);
});

test('due tomorrow: once per person and task, each in their own time zone', function () {
    $company = makeCompany();
    $madrid = memberOf($company, 'member', ['time_zone' => 'Europe/Madrid']);
    $mexico = memberOf($company, 'member', ['time_zone' => 'America/Mexico_City']);
    makeTask($company, ['title' => 'Both', 'assignees' => [$madrid, $mexico], 'due_on' => '2027-03-11']);

    // 07:30 UTC on the 10th: 08:30 in Madrid, 01:30 in Mexico City.
    Carbon::setTestNow('2027-03-10 07:30:00');
    Artisan::call('tasks:due-tomorrow');
    expect(noticesOf($madrid->id))->toBe(['task_due_tomorrow'])->and(noticesOf($mexico->id))->toBe([]);
    // 14:10 UTC: 08:10 in Mexico City. Madrid is not told twice.
    Carbon::setTestNow('2027-03-10 14:10:00');
    Artisan::call('tasks:due-tomorrow');
    Artisan::call('tasks:due-tomorrow');
    expect(noticesOf($madrid->id))->toBe(['task_due_tomorrow'])->and(noticesOf($mexico->id))->toBe(['task_due_tomorrow']);
    expect(inCompany($company, fn () => TaskAssignee::query()->whereNotNull('due_notice_sent_on')->count()))->toBe(2);
    Carbon::setTestNow();
});

test('a group filter finds tasks any of whose people is in the group', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $mia = memberOf($company);
    $leo = memberOf($company);
    $group = makeGroup($company, 'Mexico', $leo);
    makeTask($company, ['title' => 'Shared', 'assignees' => [$mia, $leo]]);
    makeTask($company, ['title' => 'Mia only', 'assignee' => $mia]);

    expect(taskTitles($owner, $company, "?filter[group]={$group->id}"))->toBe(['Shared']);
});
