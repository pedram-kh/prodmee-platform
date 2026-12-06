<?php

use App\Domain\Slate\Models\Task;
use App\Domain\Slate\Models\TaskAssignee;
use App\Domain\Slate\Models\TaskComment;
use App\Domain\Tenancy\Models\Membership;
use Illuminate\Database\QueryException;

/*
| CH-010: the database keeps a task, its project, its people (CH-011 X3: `task_assignees`) and its
| comments inside one company; a person who leaves the company leaves their tasks, the tasks stay.
*/

test('a task cannot point at another company\'s project or person', function () {
    $acme = makeCompany();
    $beta = makeCompany();
    $theirs = makeProject($beta);
    $sam = memberOf($beta);

    expect(fn () => inCompany($acme, fn () => Task::query()->create(['title' => 'X', 'project_id' => $theirs->id])))->toThrow(QueryException::class);
});

test('an assignee of another company, or another company\'s task, is refused by the keys', function () {
    $acme = makeCompany();
    $beta = makeCompany();
    $sam = memberOf($beta);
    $mine = makeTask($acme);
    $theirs = makeTask($beta);
    $mia = memberOf($acme);

    expect(fn () => inCompany($acme, fn () => TaskAssignee::query()->create(['task_id' => $mine->id, 'user_id' => $sam->id])))->toThrow(QueryException::class)
        ->and(fn () => inCompany($acme, fn () => TaskAssignee::query()->create(['task_id' => $theirs->id, 'user_id' => $mia->id])))->toThrow(QueryException::class);
});

test('a task has each person once', function () {
    $acme = makeCompany();
    $mia = memberOf($acme);
    $task = makeTask($acme, ['assignee' => $mia]);

    expect(fn () => inCompany($acme, fn () => TaskAssignee::query()->create(['task_id' => $task->id, 'user_id' => $mia->id])))->toThrow(QueryException::class);
});

test('a comment cannot point at another company\'s task', function () {
    $acme = makeCompany();
    $beta = makeCompany();
    $theirs = makeTask($beta);

    expect(fn () => inCompany($acme, fn () => TaskComment::query()->create(['task_id' => $theirs->id, 'body' => 'x'])))->toThrow(QueryException::class);
});

test('a person who leaves the company leaves their tasks; the tasks and their company stay', function () {
    $company = makeCompany();
    $leo = memberOf($company);
    $task = makeTask($company, ['assignee' => $leo]);

    inCompany($company, fn () => Membership::query()->where('user_id', $leo->id)->delete());

    $row = inCompany($company, fn () => Task::query()->with('assignees')->findOrFail($task->id));
    expect($row->assigneeIds())->toBe([])->and($row->company_id)->toBe($company->id);
});
