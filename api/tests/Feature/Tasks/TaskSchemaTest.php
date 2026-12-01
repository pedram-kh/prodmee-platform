<?php

use App\Domain\Slate\Models\Task;
use App\Domain\Slate\Models\TaskComment;
use App\Domain\Tenancy\Models\Membership;
use Illuminate\Database\QueryException;

/*
| CH-010: the database keeps a task, its project, its assignee and its comments inside one company;
| a person who leaves the company leaves their tasks unassigned, the company untouched.
*/

test('a task cannot point at another company\'s project or person', function () {
    $acme = makeCompany();
    $beta = makeCompany();
    $theirs = makeProject($beta);
    $sam = memberOf($beta);

    expect(fn () => inCompany($acme, fn () => Task::query()->create(['title' => 'X', 'project_id' => $theirs->id])))->toThrow(QueryException::class);
});

test('an assignee of another company is refused by the key', function () {
    $acme = makeCompany();
    $beta = makeCompany();
    $sam = memberOf($beta);

    expect(fn () => inCompany($acme, fn () => Task::query()->create(['title' => 'X', 'assignee_id' => $sam->id])))->toThrow(QueryException::class);
});

test('a comment cannot point at another company\'s task', function () {
    $acme = makeCompany();
    $beta = makeCompany();
    $theirs = makeTask($beta);

    expect(fn () => inCompany($acme, fn () => TaskComment::query()->create(['task_id' => $theirs->id, 'body' => 'x'])))->toThrow(QueryException::class);
});

test('a person who leaves the company leaves their tasks unassigned; the company column is untouched', function () {
    $company = makeCompany();
    $leo = memberOf($company);
    $task = makeTask($company, ['assignee' => $leo]);

    inCompany($company, fn () => Membership::query()->where('user_id', $leo->id)->delete());

    $row = inCompany($company, fn () => Task::query()->findOrFail($task->id));
    expect($row->assignee_id)->toBeNull()->and($row->company_id)->toBe($company->id);
});
