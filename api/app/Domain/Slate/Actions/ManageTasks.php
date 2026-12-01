<?php

namespace App\Domain\Slate\Actions;

use App\Domain\Platform\Services\Activity;
use App\Domain\Platform\Services\ActivityEvent;
use App\Domain\Platform\Services\Notifications;
use App\Domain\Platform\Services\NotificationType;
use App\Domain\Slate\Exceptions\ProjectArchived;
use App\Domain\Slate\Exceptions\TaskStatusConflict;
use App\Domain\Slate\Models\Project;
use App\Domain\Slate\Models\Task;
use App\Domain\Slate\Models\TaskComment;
use App\Domain\Slate\Services\ProjectAccess;
use App\Domain\Slate\Services\TaskAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Every change to a task (CH-010 T2, T3; the policy decided who may). One transaction each, with its
 * activity row (P5 = A) and its notices after commit (P4 = A; never the actor):
 *
 * - The project must be one the actor sees, and not archived for a new task or a move into it (P6).
 * - The assignee must see the project (K2: `TaskAccess::assignable`); they are told (`task_assigned`).
 * - A status move is a compare-and-set on `from` (409 `task_status_conflict`), as a project's stage.
 * - A new due date may be told again ("due tomorrow" once per task and due date, K5).
 */
final class ManageTasks
{
    public function __construct(
        private readonly TaskAccess $tasks,
        private readonly ProjectAccess $projects,
        private readonly Activity $activity,
        private readonly Notifications $notifications,
    ) {}

    /**
     * @param  array{title: string, description?: string|null, assignee_id?: string|null, project_id?: string|null, due_on?: string|null, priority?: string, status?: string}  $fields
     */
    public function create(array $fields, string $actorId): Task
    {
        $projectId = $fields['project_id'] ?? null;
        $this->checkProject($projectId, true);
        $assignee = $fields['assignee_id'] ?? null;
        $this->checkAssignee($projectId, $assignee);

        return DB::transaction(function () use ($fields, $actorId, $assignee): Task {
            $task = Task::query()->create($fields + ['created_by' => $actorId]);
            if ($task->status === 'done') {
                $task->completed_at = now();
                $task->save();
            }
            $this->activity->company(ActivityEvent::TaskCreated, $actorId, 'task', $task->id);
            if ($assignee !== null) {
                $this->notifications->notify(NotificationType::TaskAssigned, $assignee, $actorId, $task->company_id, ['task' => $task->id]);
            }

            return $task;
        });
    }

    /** @param  array<string, string|null>  $changes  columns of Task::EDITABLE */
    public function update(Task $task, array $changes, string $actorId): Task
    {
        $changes = array_intersect_key($changes, array_flip(Task::EDITABLE));
        $projectId = array_key_exists('project_id', $changes) ? $changes['project_id'] : $task->project_id;
        if (array_key_exists('project_id', $changes) && $changes['project_id'] !== $task->project_id) {
            $this->checkProject($projectId, true);
        }
        $assignee = array_key_exists('assignee_id', $changes) ? $changes['assignee_id'] : $task->assignee_id;
        if ($assignee !== null && ($assignee !== $task->assignee_id || $projectId !== $task->project_id)) {
            $this->checkAssignee($projectId, $assignee);
        }

        return DB::transaction(function () use ($task, $changes, $actorId): Task {
            $before = $task->assignee_id;
            $task->fill($changes);
            $dirty = array_keys($task->getDirty());
            if ($dirty === []) {
                return $task;
            }
            if (in_array('due_on', $dirty, true)) {
                $task->due_notice_sent_on = null;
            }
            if (in_array('assignee_id', $dirty, true) || in_array('project_id', $dirty, true)) {
                $task->assignee_access_lost_notified_on = null;
            }
            $task->save();
            $names = ['title' => 'title', 'description' => 'description', 'due_on' => 'due_on', 'priority' => 'priority', 'project_id' => 'project'];
            $fields = array_values(array_unique(array_filter(array_map(fn (string $c) => $names[$c] ?? null, $dirty))));
            if ($fields !== []) {
                $this->activity->company(ActivityEvent::TaskUpdated, $actorId, 'task', $task->id, ['fields' => $fields]);
            }
            if (in_array('assignee_id', $dirty, true)) {
                $this->activity->company(ActivityEvent::TaskReassigned, $actorId, 'task', $task->id, $task->assignee_id === null ? [] : ['person' => $task->assignee_id]);
                if ($task->assignee_id !== null && $task->assignee_id !== $before) {
                    $this->notifications->notify(NotificationType::TaskAssigned, $task->assignee_id, $actorId, $task->company_id, ['task' => $task->id]);
                }
            }

            return $task;
        });
    }

    /** Move a task from one status to another (compare-and-set). */
    public function move(Task $task, string $from, string $to, string $actorId): Task
    {
        if ($from === $to) {
            return $task;
        }

        return DB::transaction(function () use ($task, $from, $to, $actorId): Task {
            $moved = Task::query()->whereKey($task->id)->where('status', $from)->update([
                'status' => $to,
                'completed_at' => $to === 'done' ? now() : null,
                'updated_at' => now(),
            ]);
            if ($moved === 0) {
                if (Task::query()->whereKey($task->id)->value('status') === $to) {
                    return $task->refresh();
                }
                throw new TaskStatusConflict;
            }
            $this->activity->company(ActivityEvent::TaskStatusChanged, $actorId, 'task', $task->id, ['from' => $from, 'to' => $to]);

            return $task->refresh();
        });
    }

    public function delete(Task $task, string $actorId): void
    {
        DB::transaction(function () use ($task, $actorId): void {
            $task->delete();
            $this->activity->company(ActivityEvent::TaskDeleted, $actorId, 'task', $task->id);
        });
    }

    /** A comment; the assignee and the creator are told (never the commenter, P4 = A). */
    public function comment(Task $task, string $body, string $actorId): TaskComment
    {
        return DB::transaction(function () use ($task, $body, $actorId): TaskComment {
            $comment = TaskComment::query()->create(['task_id' => $task->id, 'author_id' => $actorId, 'body' => $body]);
            foreach (array_unique(array_filter([$task->assignee_id, $task->created_by], 'is_string')) as $userId) {
                $this->notifications->notify(NotificationType::TaskCommented, $userId, $actorId, $task->company_id, ['task' => $task->id]);
            }

            return $comment;
        });
    }

    public function deleteComment(Task $task, TaskComment $comment, string $actorId): void
    {
        DB::transaction(function () use ($task, $comment, $actorId): void {
            $comment->deleted_by = $actorId;
            $comment->save();
            $comment->delete();
            $this->activity->company(ActivityEvent::TaskCommentDeleted, $actorId, 'task', $task->id);
        });
    }

    private function checkProject(?string $projectId, bool $live): void
    {
        if ($projectId === null) {
            return;
        }
        $project = $this->projects->find($projectId);
        if (! $project instanceof Project) {
            throw ValidationException::withMessages(['projectId' => __('tasks.validation.project_not_found')]);
        }
        if ($live && $project->trashed()) {
            throw new ProjectArchived;
        }
    }

    private function checkAssignee(?string $projectId, ?string $assignee): void
    {
        if ($assignee !== null && ! $this->tasks->assignable($projectId, $assignee)) {
            throw ValidationException::withMessages(['assigneeId' => __('tasks.validation.assignee_cannot_see')]);
        }
    }
}
