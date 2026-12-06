<?php

namespace App\Domain\Slate\Services;

use App\Domain\Platform\Services\Notifications;
use App\Domain\Platform\Services\NotificationType;
use App\Domain\Slate\Models\Task;
use App\Domain\Slate\Models\TaskAssignee;
use Illuminate\Support\Facades\DB;

/**
 * K2 (CH-010; per person since CH-011 X3): an assignee who loses access to a task's project (taken off the project, out of a
 * group that was on it, the group taken off, the role changed to external, the membership disabled)
 * no longer sees the task (TaskAccess); the task keeps their name and shows "no longer has access"
 * to those who see it; the task's creator is told **once per person** (`task_assignee_lost_access`). Called after
 * every change that can take access away, for the people (or the project) it touched; it runs after
 * commit. Access regained clears the mark, so a later loss is told again.
 */
final class TaskAssignees
{
    public function __construct(private readonly TaskAccess $access, private readonly Notifications $notifications) {}

    /** @param  list<string>|null  $userIds */
    public function sweep(?array $userIds = null, ?string $projectId = null): void
    {
        DB::afterCommit(fn () => $this->run($userIds, $projectId));
    }

    /** @param  list<string>|null  $userIds */
    private function run(?array $userIds, ?string $projectId): void
    {
        if ($userIds === []) {
            return;
        }
        $query = Task::query()->with('assignees')->whereNotNull('project_id')->where('status', '!=', 'done');
        if ($userIds !== null) {
            $query->assignedToAny($userIds);
        }
        if ($projectId !== null) {
            $query->where('project_id', $projectId);
        }
        $tasks = array_values($query->get()->all());
        $sees = $this->access->assigneesSee($tasks);
        foreach ($tasks as $task) {
            foreach ($task->assignees as $row) {
                if ($userIds !== null && ! in_array($row->user_id, $userIds, true)) {
                    continue;
                }
                $seesIt = $sees[$task->id][$row->user_id] ?? false;
                if (! $seesIt && $row->access_lost_notified_on === null) {
                    TaskAssignee::query()->whereKey($row->id)->update(['access_lost_notified_on' => now()->toDateString()]);
                    if ($task->created_by !== null && $task->created_by !== $row->user_id) {
                        $this->notifications->notify(NotificationType::TaskAssigneeLostAccess, $task->created_by, null, $task->company_id, ['task' => $task->id]);
                    }
                } elseif ($seesIt && $row->access_lost_notified_on !== null) {
                    TaskAssignee::query()->whereKey($row->id)->update(['access_lost_notified_on' => null]);
                }
            }
        }
    }
}
