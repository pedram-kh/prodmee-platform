<?php

use App\Domain\Platform\Models\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;

use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

/*
| CH-010 T3e, P4 = A, K5: in-app notices: assigned (never to oneself), reassigned (the new assignee), a
| comment (the assignee and the creator, never the commenter), due tomorrow (from 08:00 the day before
| in the assignee's time zone, UTC without one; once per task and due date; idempotent).
*/

/** @return list<string> notification types this person got, oldest first */
function noticesOf(string $userId): array
{
    /** @var list<string> */
    return Notification::query()->where('user_id', $userId)->orderBy('created_at')->pluck('type')->all();
}

test('assigned: the assignee is told, never the person assigning themself; reassigned: the new one', function () {
    $company = makeCompany();
    $owner = memberOf($company, 'owner');
    $mia = memberOf($company);
    $leo = memberOf($company);
    $h = actingInCompany($owner, $company);

    postJson('/api/v1/tasks', ['title' => 'Mine', 'assigneeId' => $owner->id], $h)->assertCreated();
    $id = jsonString(postJson('/api/v1/tasks', ['title' => 'Hers', 'assigneeId' => $mia->id], $h), 'data.id');
    patchJson("/api/v1/tasks/{$id}", ['assigneeId' => $leo->id], $h)->assertOk();

    expect(noticesOf($owner->id))->toBe([])
        ->and(noticesOf($mia->id))->toBe(['task_assigned'])
        ->and(noticesOf($leo->id))->toBe(['task_assigned']);
});

test('a comment tells the assignee and the creator, never the commenter', function () {
    $company = makeCompany();
    $creator = memberOf($company);
    $assignee = memberOf($company);
    $other = memberOf($company);
    $task = makeTask($company, ['creator' => $creator, 'assignee' => $assignee]);

    postJson("/api/v1/tasks/{$task->id}/comments", ['body' => 'Ready?'], actingInCompany($other, $company))->assertCreated();
    app('auth')->forgetGuards();
    postJson("/api/v1/tasks/{$task->id}/comments", ['body' => 'Yes'], actingInCompany($assignee, $company))->assertCreated();

    expect(noticesOf($creator->id))->toBe(['task_commented', 'task_commented'])
        ->and(noticesOf($assignee->id))->toBe(['task_commented'])
        ->and(noticesOf($other->id))->toBe([]);
});

test('due tomorrow: from 08:00 the day before where the assignee is; once; a new due date is told again', function () {
    $company = makeCompany();
    $madrid = memberOf($company, 'member', ['time_zone' => 'Europe/Madrid']);
    $mexico = memberOf($company, 'member', ['time_zone' => 'America/Mexico_City']);
    $nowhere = memberOf($company);
    $a = makeTask($company, ['title' => 'Madrid', 'assignee' => $madrid, 'due_on' => '2027-03-11']);
    $b = makeTask($company, ['title' => 'Mexico', 'assignee' => $mexico, 'due_on' => '2027-03-11']);
    $c = makeTask($company, ['title' => 'UTC', 'assignee' => $nowhere, 'due_on' => '2027-03-11']);

    // 07:30 UTC on the 10th: 08:30 in Madrid (UTC+1), 01:30 in Mexico City (UTC−6), 07:30 UTC.
    Carbon::setTestNow('2027-03-10 07:30:00');
    Artisan::call('tasks:due-tomorrow');
    expect(noticesOf($madrid->id))->toBe(['task_due_tomorrow'])->and(noticesOf($mexico->id))->toBe([])->and(noticesOf($nowhere->id))->toBe([]);

    // 14:10 UTC: 08:10 in Mexico City; 14:10 UTC. Madrid is not told twice.
    Carbon::setTestNow('2027-03-10 14:10:00');
    Artisan::call('tasks:due-tomorrow');
    Artisan::call('tasks:due-tomorrow');
    expect(noticesOf($madrid->id))->toBe(['task_due_tomorrow'])->and(noticesOf($mexico->id))->toBe(['task_due_tomorrow'])->and(noticesOf($nowhere->id))->toBe(['task_due_tomorrow']);

    // A new due date is told again, the day before it.
    patchJson("/api/v1/tasks/{$a->id}", ['dueOn' => '2027-03-12'], actingInCompany($madrid, $company))->assertOk();
    Carbon::setTestNow('2027-03-11 09:00:00');
    Artisan::call('tasks:due-tomorrow');
    expect(noticesOf($madrid->id))->toBe(['task_due_tomorrow', 'task_due_tomorrow']);
    Carbon::setTestNow();
});

test('due tomorrow: a done task, one with no assignee or no due date, is never told; the dry run tells nobody', function () {
    $company = makeCompany();
    $mia = memberOf($company);
    makeTask($company, ['assignee' => $mia, 'due_on' => '2027-03-11', 'status' => 'done']);
    makeTask($company, ['due_on' => '2027-03-11']);
    makeTask($company, ['assignee' => $mia]);
    makeTask($company, ['title' => 'Counts', 'assignee' => $mia, 'due_on' => '2027-03-11']);

    Carbon::setTestNow('2027-03-10 12:00:00');
    Artisan::call('tasks:due-tomorrow', ['--dry-run' => true]);
    expect(Artisan::output())->toContain('[dry-run] would tell 1 assignee notice(s).')
        ->and(noticesOf($mia->id))->toBe([]);
    Carbon::setTestNow();
});
