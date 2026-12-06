<?php

use App\Domain\Identity\Models\User;
use App\Domain\Sicala\Services\Tool;
use App\Domain\Slate\Models\Task;
use App\Domain\Slate\Sicala\Tools\CompleteTaskTool;
use App\Domain\Slate\Sicala\Tools\CreateTaskTool;
use App\Domain\Slate\Sicala\Tools\DeleteTaskTool;
use App\Domain\Slate\Sicala\Tools\SearchTasks;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Carbon;

/*
| CH-010 T8: Sícala's task tools: reads through TaskAccess; writes are proposals (ToolRisk::Write)
| with the routes' refusals; never offered to an external.
*/

/**
 * @param  class-string<Tool>  $tool
 * @param  array<string, mixed>  $arguments
 */
function taskTool(string $tool, User $user, Company $company, array $arguments, string $method = 'run'): mixed
{
    return asMemberOf($company, $user, function () use ($tool, $user, $company, $arguments, $method) {
        $instance = app($tool);
        assert($instance instanceof Tool);
        if ($method === 'allowed') {
            return $instance->allowed(toolContext($user, $company));
        }

        return $instance->{$method}($arguments, toolContext($user, $company));
    });
}

test('search_tasks: my open tasks by default, due within days, overdue in my zone', function () {
    Carbon::setTestNow('2027-03-10 12:00:00');
    $company = makeCompany();
    $mia = memberOf($company, 'member', ['time_zone' => 'Europe/Madrid']);
    makeTask($company, ['title' => 'Late', 'assignee' => $mia, 'due_on' => '2027-03-01']);
    makeTask($company, ['title' => 'Soon', 'assignee' => $mia, 'due_on' => '2027-03-12']);
    makeTask($company, ['title' => 'Someone else', 'assignee' => memberOf($company), 'due_on' => '2027-03-12']);

    $mine = taskTool(SearchTasks::class, $mia, $company, ['dueWithinDays' => 7]);
    expect(data_get($mine, 'tasks.*.title'))->toBe(['Late', 'Soon'])
        ->and(data_get($mine, 'tasks.0.overdue'))->toBeTrue()
        ->and(data_get($mine, 'tasks.1.status'))->toBe('To do');
    Carbon::setTestNow();
});

test('create_task: a Write proposal; the assignee must see the project; the person asking by default', function () {
    $company = makeCompany();
    $mia = memberOf($company);
    $off = memberOf($company);
    $project = makeProject($company, ['people' => [$mia]]);

    expect(app(CreateTaskTool::class)->risk()->name)->toBe('Write');
    expect(taskTool(CreateTaskTool::class, $mia, $company, ['title' => 'Call', 'projectId' => $project->id, 'assigneeIds' => [$off->id]], 'authorize'))->toBe('invalid_input:assigneeIds.0')
        ->and(taskTool(CreateTaskTool::class, $mia, $company, ['title' => 'Call', 'projectId' => $project->id], 'authorize'))->toBeNull();
    taskTool(CreateTaskTool::class, $mia, $company, ['title' => 'Call', 'projectId' => $project->id]);
    expect(inCompany($company, fn () => Task::query()->sole()->assigneeIds()))->toBe([$mia->id]);
});

test('complete_task and delete_task: by id; delete only by its creator, owners and admins', function () {
    $company = makeCompany();
    $creator = memberOf($company);
    $other = memberOf($company);
    $task = makeTask($company, ['creator' => $creator, 'assignee' => $other]);

    taskTool(CompleteTaskTool::class, $other, $company, ['taskId' => $task->id]);
    expect(inCompany($company, fn () => Task::query()->findOrFail($task->id)->status))->toBe('done')
        ->and(taskTool(DeleteTaskTool::class, $other, $company, ['taskId' => $task->id], 'authorize'))->toBe('forbidden')
        ->and(taskTool(DeleteTaskTool::class, $creator, $company, ['taskId' => $task->id], 'authorize'))->toBeNull()
        ->and(taskTool(CompleteTaskTool::class, $other, $company, ['taskId' => '00000000-0000-7000-8000-000000000000'], 'authorize'))->toBe('not_found');
});

test('never offered to an external', function () {
    $company = makeCompany();
    $external = memberOf($company, 'external');

    foreach ([SearchTasks::class, CreateTaskTool::class, CompleteTaskTool::class, DeleteTaskTool::class] as $tool) {
        expect(taskTool($tool, $external, $company, [], 'allowed'))->toBeFalse();
    }
});
