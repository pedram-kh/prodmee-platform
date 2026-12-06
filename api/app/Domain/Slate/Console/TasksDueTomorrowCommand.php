<?php

namespace App\Domain\Slate\Console;

use App\Domain\Identity\Services\Accounts;
use App\Domain\Platform\Services\Notifications;
use App\Domain\Platform\Services\NotificationType;
use App\Domain\Slate\Models\TaskAssignee;
use App\Domain\Tenancy\Services\Companies;
use App\Support\Tenancy\CurrentCompany;
use App\Support\Time\PersonTime;
use Illuminate\Console\Command;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\Log;

/**
 * CH-010 T3e, K5: "due tomorrow", in-app, once per task and due date, in the assignee's time zone
 * (UTC when they have none yet): sent from 08:00 on the day before, where the assignee is. Runs
 * hourly (routes/console.php); idempotent (`tasks.due_notice_sent_on` holds the due date told).
 * Inside each company in turn (setter S3). A done or deleted task, or one without an assignee or a
 * due date, is never told.
 */
final class TasksDueTomorrowCommand extends Command
{
    protected $signature = 'tasks:due-tomorrow {--dry-run : Count only; tell nobody} {--limit=2000 : At most this many notices in this run}';

    protected $description = 'Tell assignees, in-app, about their tasks due tomorrow where they are (CH-010)';

    public function handle(Companies $companies, CurrentCompany $current, Accounts $accounts, Notifications $notifications): int
    {
        $dry = (bool) $this->option('dry-run');
        $limit = max(1, (int) (is_numeric($l = $this->option('limit')) ? $l : 2000));
        $told = 0;
        // Any zone's "tomorrow" lies within UTC's today − 1 … today + 2.
        $from = now('UTC')->subDay()->toDateString();
        $to = now('UTC')->addDays(2)->toDateString();
        foreach ($companies->ids() as $companyId) {
            if ($told >= $limit) {
                break;
            }
            $told += $current->runAs($companyId, function () use ($companyId, $accounts, $notifications, $dry, $limit, $told, $from, $to): int {
                // CH-011 X3: one notice per person on the task and due date (`task_assignees`).
                $rows = TaskAssignee::query()->join('tasks', function (JoinClause $join): void {
                    $join->on('tasks.id', '=', 'task_assignees.task_id')->on('tasks.company_id', '=', 'task_assignees.company_id');
                })
                    ->where('tasks.status', '!=', 'done')->whereNull('tasks.deleted_at')->whereBetween('tasks.due_on', [$from, $to])
                    ->where(fn ($q) => $q->whereNull('task_assignees.due_notice_sent_on')->orWhereColumn('task_assignees.due_notice_sent_on', '!=', 'tasks.due_on'))
                    ->orderBy('tasks.due_on')->orderBy('tasks.id')->orderBy('task_assignees.user_id')
                    ->get(['task_assignees.id', 'task_assignees.user_id', 'task_assignees.task_id', 'tasks.due_on as task_due_on'])->all();
                $zones = $accounts->timeZones(array_values(array_unique(array_map(fn (TaskAssignee $r) => $r->user_id, $rows))));
                $n = 0;
                foreach ($rows as $row) {
                    $due = $row->getAttribute('task_due_on');
                    $dueOn = is_string($due) ? substr($due, 0, 10) : null;
                    if ($told + $n >= $limit || $dueOn === null) {
                        continue;
                    }
                    $local = PersonTime::now($zones[$row->user_id] ?? null);
                    if ($local->addDay()->toDateString() !== $dueOn || $local->hour < 8) {
                        continue;
                    }
                    $n++;
                    if (! $dry) {
                        TaskAssignee::query()->whereKey($row->id)->update(['due_notice_sent_on' => $dueOn]);
                        $notifications->notify(NotificationType::TaskDueTomorrow, $row->user_id, null, $companyId, ['task' => $row->task_id]);
                    }
                }

                return $n;
            });
        }
        Log::info('tasks.due_tomorrow', ['told' => $dry ? 0 : $told, 'due' => $told, 'dry_run' => $dry]);
        $this->info(($dry ? '[dry-run] would tell ' : 'told ').$told.' assignee notice(s).');

        return self::SUCCESS;
    }
}
