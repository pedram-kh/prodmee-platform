<?php

use App\Domain\Platform\Models\CompanyActivity;
use App\Domain\Platform\Models\Notification;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\Task;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
| CH-010 P1 = A, K2, P6, T3b: who may change, reassign, move, comment and delete; the status move is a
| compare-and-set; quick add takes the column's status; the assignee must see the project; no new
| task on an archived project, while its open tasks can still be completed.
*/

test('quick add: a title and the column\'s status; the creator is recorded, the activity too', function () {
    $company = makeCompany();
    $mia = memberOf($company);
    $res = postJson('/api/v1/tasks', ['title' => 'Call the agent', 'status' => 'in_progress'], actingInCompany($mia, $company))->assertCreated();

    expect($res->json('data.status'))->toBe('in_progress')
        ->and($res->json('data.createdBy.id'))->toBe($mia->id)
        ->and($res->json('data.priority'))->toBe('medium');
    expect(inCompany($company, fn () => CompanyActivity::query()->where('event', 'task.created')->count()))->toBe(1);
});

test('edit and reassign: its creator, its assignee, owners and admins; not another member', function () {
    $company = makeCompany();
    $creator = memberOf($company);
    $assignee = memberOf($company);
    $other = memberOf($company);
    $task = makeTask($company, ['title' => 'T', 'creator' => $creator, 'assignee' => $assignee]);

    foreach ([$creator, $assignee, memberOf($company, 'owner'), memberOf($company, 'admin')] as $person) {
        app('auth')->forgetGuards();
        patchJson("/api/v1/tasks/{$task->id}", ['priority' => 'high'], actingInCompany($person, $company))->assertOk();
    }
    app('auth')->forgetGuards();
    patchJson("/api/v1/tasks/{$task->id}", ['title' => 'Mine now'], actingInCompany($other, $company))->assertForbidden();
    // Anyone who sees it moves its status and comments.
    app('auth')->forgetGuards();
    postJson("/api/v1/tasks/{$task->id}/status", ['from' => 'todo', 'to' => 'review'], actingInCompany($other, $company))->assertOk();
    app('auth')->forgetGuards();
    postJson("/api/v1/tasks/{$task->id}/comments", ['body' => 'Looks good'], actingInCompany($other, $company))->assertCreated();
});

test('delete: its creator, owners and admins; not its assignee or another member', function () {
    $company = makeCompany();
    $creator = memberOf($company);
    $assignee = memberOf($company);
    $mk = fn () => makeTask($company, ['creator' => $creator, 'assignee' => $assignee]);

    $t = $mk();
    deleteJson("/api/v1/tasks/{$t->id}", [], actingInCompany($assignee, $company))->assertForbidden();
    app('auth')->forgetGuards();
    deleteJson("/api/v1/tasks/{$t->id}", [], actingInCompany($creator, $company))->assertNoContent();
    app('auth')->forgetGuards();
    deleteJson('/api/v1/tasks/'.$mk()->id, [], actingInCompany(memberOf($company, 'admin'), $company))->assertNoContent();
    expect(inCompany($company, fn () => Task::query()->withTrashed()->whereNotNull('deleted_at')->count()))->toBe(2);
});

test('the status move is a compare-and-set: a stale "from" is 409; done records the time', function () {
    $company = makeCompany();
    $mia = memberOf($company);
    $task = makeTask($company, ['assignee' => $mia]);
    $h = actingInCompany($mia, $company);

    postJson("/api/v1/tasks/{$task->id}/status", ['from' => 'todo', 'to' => 'done'], $h)->assertOk()->assertJsonPath('data.status', 'done');
    expect(inCompany($company, fn () => Task::query()->findOrFail($task->id)->completed_at))->not->toBeNull();
    postJson("/api/v1/tasks/{$task->id}/status", ['from' => 'todo', 'to' => 'review'], $h)->assertStatus(409)->assertJsonPath('error.code', 'task_status_conflict');
});

test('K2: a project task can be given only to someone who sees the project', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $on = memberOf($company);
    $off = memberOf($company);
    $external = memberOf($company, 'external');
    $project = makeProject($company, ['people' => [$on, $external]]);
    $h = actingInCompany($owner, $company);

    postJson('/api/v1/tasks', ['title' => 'A', 'projectId' => $project->id, 'assigneeIds' => [$on->id]], $h)->assertCreated();
    foreach ([$off, $external] as $person) {
        postJson('/api/v1/tasks', ['title' => 'B', 'projectId' => $project->id, 'assigneeIds' => [$person->id]], $h)
            ->assertUnprocessable()->assertJsonValidationErrors('assigneeIds.0', 'error.fields');
    }
    // Without a project: any owner, admin or member, never an external.
    postJson('/api/v1/tasks', ['title' => 'C', 'assigneeIds' => [$off->id]], $h)->assertCreated();
    postJson('/api/v1/tasks', ['title' => 'D', 'assigneeIds' => [$external->id]], $h)->assertUnprocessable();
    // Moving a task to a project its assignee does not see is refused the same way.
    $id = jsonString(postJson('/api/v1/tasks', ['title' => 'E', 'assigneeIds' => [$off->id]], $h), 'data.id');
    patchJson("/api/v1/tasks/{$id}", ['projectId' => $project->id], $h)->assertUnprocessable()->assertJsonValidationErrors('assigneeIds.0', 'error.fields');
});

test('K2: an assignee who loses access no longer sees the task; it keeps their name, marked, and the creator is told once', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner', ['name' => 'Olivia']);
    $leo = memberOf($company, 'member', ['name' => 'Leo']);
    $project = makeProject($company, ['title' => 'Ferry', 'people' => [$leo]]);
    $task = makeTask($company, ['title' => 'Cut', 'project' => $project, 'assignee' => $leo, 'creator' => $owner]);
    $h = actingInCompany($owner, $company);

    deleteJson("/api/v1/projects/{$project->id}/people/{$leo->id}", [], $h)->assertOk();

    expect(taskTitles($leo, $company))->toBe([]);
    app('auth')->forgetGuards();
    $seen = getJson("/api/v1/tasks/{$task->id}", actingInCompany($owner, $company))->assertOk();
    expect($seen->json('data.assignees.0.name'))->toBe('Leo')
        ->and($seen->json('data.assignees.0.hasAccess'))->toBeFalse();
    $told = Notification::query()->where('user_id', $owner->id)->where('type', 'task_assignee_lost_access')->get();
    expect($told)->toHaveCount(1);
    // Another change that touches him tells nobody again.
    app('auth')->forgetGuards();
    postJson("/api/v1/projects/{$project->id}/people", ['membershipId' => membershipOf($company, memberOf($company))->id], actingInCompany($owner, $company))->assertOk();
    expect(Notification::query()->where('type', 'task_assignee_lost_access')->count())->toBe(1);
});

test('K2: losing access through a group (taken out of it) is the same path', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $leo = memberOf($company);
    $project = makeProject($company, ['title' => 'Ferry']);
    $group = makeGroup($company, 'Mexico', $leo);
    groupOnProject($project, $group);
    $task = makeTask($company, ['project' => $project, 'assignee' => $leo, 'creator' => $owner]);

    deleteJson("/api/v1/company/groups/{$group->id}/members/{$leo->id}", [], actingInCompany($owner, $company))->assertOk();

    expect(taskTitles($leo, $company))->toBe([]);
    expect(Notification::query()->where('user_id', $owner->id)->where('type', 'task_assignee_lost_access')->count())->toBe(1);
    app('auth')->forgetGuards();
    expect(getJson("/api/v1/tasks/{$task->id}", actingInCompany($owner, $company))->json('data.assignees.0.hasAccess'))->toBeFalse();
});

test('P6: no new task on an archived project; its open tasks stay, marked, and can be completed', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $project = makeProject($company, ['title' => 'Old']);
    $task = makeTask($company, ['title' => 'Wrap up', 'project' => $project]);
    inCompany($company, fn () => Project::query()->findOrFail($project->id)->delete());
    $h = actingInCompany($owner, $company);

    postJson('/api/v1/tasks', ['title' => 'New', 'projectId' => $project->id], $h)->assertStatus(409)->assertJsonPath('error.code', 'project_archived');
    expect(getJson("/api/v1/tasks/{$task->id}", $h)->json('data.project.archived'))->toBeTrue();
    postJson("/api/v1/tasks/{$task->id}/status", ['from' => 'todo', 'to' => 'done'], $h)->assertOk();
});

test('every change is in the company activity, the task named', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $mia = memberOf($company);
    $h = actingInCompany($owner, $company);
    $id = jsonString(postJson('/api/v1/tasks', ['title' => 'Plan'], $h), 'data.id');
    patchJson("/api/v1/tasks/{$id}", ['title' => 'Plan B', 'assigneeIds' => [$mia->id]], $h)->assertOk();
    postJson("/api/v1/tasks/{$id}/status", ['from' => 'todo', 'to' => 'done'], $h)->assertOk();
    deleteJson("/api/v1/tasks/{$id}", [], $h)->assertNoContent();

    $rows = getJson('/api/v1/company/activity', $h)->collect('data');
    expect($rows->pluck('event')->take(5)->all())->toBe(['task.deleted', 'task.status_changed', 'task.reassigned', 'task.updated', 'task.created'])
        ->and(data_get($rows->first(), 'subject.label'))->toBe('Plan B');
});
