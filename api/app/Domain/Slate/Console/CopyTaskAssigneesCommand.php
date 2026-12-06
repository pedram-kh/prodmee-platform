<?php

namespace App\Domain\Slate\Console;

use App\Domain\Slate\Models\Task;
use App\Domain\Slate\Models\TaskAssignee;
use App\Domain\Tenancy\Services\Companies;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * CH-011 X3 (Pedram 2026-12-06): copy each task's old single assignee (`tasks.assignee_id`) into
 * `task_assignees`, with its "due tomorrow" and "lost access" marks, inside each company in turn
 * (setter S3: the company is named explicitly). Deleted tasks too. A task that already has that
 * person in `task_assignees` is skipped, so a second run copies nothing. `tasks` is only read.
 */
final class CopyTaskAssigneesCommand extends Command
{
    protected $signature = 'tasks:copy-assignees {--dry-run : Count only; change nothing} {--limit=5000 : At most this many tasks in this run}';

    protected $description = 'Copy each task\'s single assignee into task_assignees (CH-011 X3)';

    public function handle(Companies $companies, CurrentCompany $current): int
    {
        $dry = (bool) $this->option('dry-run');
        $limit = max(1, (int) (is_numeric($l = $this->option('limit')) ? $l : 5000));
        $copied = 0;
        $companiesTouched = 0;

        foreach ($companies->ids() as $companyId) {
            if ($copied >= $limit) {
                break;
            }
            $n = $current->runAs($companyId, function () use ($dry, $limit, $copied): int {
                $tasks = Task::query()->withTrashed()->whereNotNull('assignee_id')
                    ->whereNotIn('tasks.id', TaskAssignee::query()->select('task_assignees.task_id')
                        ->whereColumn('task_assignees.user_id', 'tasks.assignee_id'))
                    ->orderBy('id')->limit($limit - $copied)
                    ->get(['id', 'assignee_id', 'due_notice_sent_on', 'assignee_access_lost_notified_on'])->all();
                if (! $dry) {
                    DB::transaction(function () use ($tasks): void {
                        foreach ($tasks as $task) {
                            $row = new TaskAssignee(['task_id' => $task->id, 'user_id' => (string) $task->assignee_id]);
                            $row->due_notice_sent_on = $task->due_notice_sent_on;
                            $row->access_lost_notified_on = $task->assignee_access_lost_notified_on;
                            $row->save();
                        }
                    });
                }

                return count($tasks);
            });
            $copied += $n;
            $companiesTouched += $n > 0 ? 1 : 0;
        }

        Log::info('tasks.copy_assignees', ['dry_run' => $dry, 'tasks' => $copied, 'companies' => $companiesTouched]);
        $this->info($dry
            ? "[dry-run] would copy the assignee of {$copied} task(s) in {$companiesTouched} company(ies); nothing changed."
            : "copied the assignee of {$copied} task(s) in {$companiesTouched} company(ies).");

        return self::SUCCESS;
    }
}
