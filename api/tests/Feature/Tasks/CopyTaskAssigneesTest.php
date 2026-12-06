<?php

use App\Domain\Identity\Models\User;
use App\Domain\Slate\Models\Task;
use App\Domain\Slate\Models\TaskAssignee;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Facades\Artisan;

/*
| CH-011 X3: `tasks:copy-assignees` copies each task's old single assignee (`tasks.assignee_id`) into
| `task_assignees`, with its marks; dry run first; `--limit`; a second run copies nothing; tasks are
| only read; deleted tasks too; each company in turn.
*/

/**
 * A task as CH-010 wrote it: the old column only.
 *
 * @param  array<string, string>  $extra
 */
function oldTask(Company $company, User $user, array $extra = []): Task
{
    return inCompany($company, function () use ($user, $extra): Task {
        $task = new Task(['title' => 'Old']);
        $task->forceFill(['assignee_id' => $user->id] + $extra)->save();

        return $task;
    });
}

test('dry run, then the real run, then again: counts, marks carried, idempotent', function () {
    $acme = makeCompany();
    $beta = makeCompany();
    $mia = memberOf($acme);
    $sam = memberOf($beta);
    $marked = oldTask($acme, $mia, ['due_on' => '2027-03-11', 'due_notice_sent_on' => '2027-03-11', 'assignee_access_lost_notified_on' => '2027-03-01']);
    oldTask($acme, $mia);
    $gone = oldTask($beta, $sam);
    inCompany($beta, fn () => Task::query()->findOrFail($gone->id)->delete());
    makeTask($acme, ['title' => 'New', 'assignee' => $mia]);
    $before = inCompany($acme, fn () => Task::query()->withTrashed()->orderBy('id')->get()->toJson());

    Artisan::call('tasks:copy-assignees', ['--dry-run' => true]);
    expect(Artisan::output())->toContain('[dry-run] would copy the assignee of 3 task(s) in 2 company(ies); nothing changed.')
        ->and(TaskAssignee::query()->withoutGlobalScopes()->count())->toBe(1);

    Artisan::call('tasks:copy-assignees');
    expect(Artisan::output())->toContain('copied the assignee of 3 task(s) in 2 company(ies).')
        ->and(TaskAssignee::query()->withoutGlobalScopes()->count())->toBe(4);
    $row = inCompany($acme, fn () => TaskAssignee::query()->where('task_id', $marked->id)->sole());
    expect($row->user_id)->toBe($mia->id)
        ->and($row->due_notice_sent_on?->toDateString())->toBe('2027-03-11')
        ->and($row->access_lost_notified_on?->toDateString())->toBe('2027-03-01')
        ->and(inCompany($acme, fn () => Task::query()->withTrashed()->orderBy('id')->get()->toJson()))->toBe($before);

    Artisan::call('tasks:copy-assignees');
    expect(Artisan::output())->toContain('copied the assignee of 0 task(s) in 0 company(ies).')
        ->and(TaskAssignee::query()->withoutGlobalScopes()->count())->toBe(4);
});

test('--limit stops after that many tasks; the next run continues', function () {
    $acme = makeCompany();
    $mia = memberOf($acme);
    foreach (range(1, 3) as $i) {
        oldTask($acme, $mia);
    }

    Artisan::call('tasks:copy-assignees', ['--limit' => 2]);
    expect(Artisan::output())->toContain('copied the assignee of 2 task(s)');
    Artisan::call('tasks:copy-assignees', ['--limit' => 2]);
    expect(Artisan::output())->toContain('copied the assignee of 1 task(s)')
        ->and(TaskAssignee::query()->withoutGlobalScopes()->count())->toBe(3);
});
