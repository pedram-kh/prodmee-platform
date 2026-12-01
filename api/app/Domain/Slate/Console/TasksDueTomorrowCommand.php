<?php

namespace App\Domain\Slate\Console;

use App\Domain\Identity\Services\Accounts;
use App\Domain\Platform\Services\Notifications;
use App\Domain\Platform\Services\NotificationType;
use App\Domain\Slate\Models\Task;
use App\Domain\Tenancy\Services\Companies;
use App\Support\Tenancy\CurrentCompany;
use App\Support\Time\PersonTime;
use Illuminate\Console\Command;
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
            $told += $current->runAs($companyId, function () use ($accounts, $notifications, $dry, $limit, $told, $from, $to): int {
                $tasks = Task::query()->where('status', '!=', 'done')
                    ->whereNotNull('assignee_id')->whereBetween('due_on', [$from, $to])
                    ->where(fn ($q) => $q->whereNull('due_notice_sent_on')->orWhereColumn('due_notice_sent_on', '!=', 'due_on'))
                    ->orderBy('due_on')->orderBy('id')->get()->all();
                $zones = $accounts->timeZones(array_values(array_filter(array_map(fn (Task $t) => $t->assignee_id, $tasks), 'is_string')));
                $n = 0;
                foreach ($tasks as $task) {
                    if ($told + $n >= $limit || $task->assignee_id === null || $task->due_on === null) {
                        continue;
                    }
                    $local = PersonTime::now($zones[$task->assignee_id] ?? null);
                    if ($local->addDay()->toDateString() !== $task->due_on->toDateString() || $local->hour < 8) {
                        continue;
                    }
                    $n++;
                    if (! $dry) {
                        Task::query()->whereKey($task->id)->update(['due_notice_sent_on' => $task->due_on->toDateString()]);
                        $notifications->notify(NotificationType::TaskDueTomorrow, $task->assignee_id, null, $task->company_id, ['task' => $task->id]);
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
