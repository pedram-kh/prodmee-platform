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
use App\Domain\Slate\Models\TaskAssignee;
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
 * - Each of its people must see the project (K2: `TaskAccess::assignable`, per person; CH-011 X3);
 *   each newly added person is told (`task_assigned`), never the actor.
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
     * @param  array{title: string, description?: string|null, project_id?: string|null, due_on?: string|null, priority?: string, status?: string}  $fields
     * @param  list<string>  $assignees  user ids (CH-011 X3)
     */
    public function create(array $fields, array $assignees, string $actorId): Task
    {
        $projectId = $fields['project_id'] ?? null;
        $assignees = array_values(array_unique($assignees));
        $this->checkProject($projectId, true);
        $this->checkAssignees($projectId, $assignees);

        return DB::transaction(function () use ($fields, $actorId, $assignees): Task {
            $task = Task::query()->create($fields + ['created_by' => $actorId]);
            if ($task->status === 'done') {
                $task->completed_at = now();
                $task->save();
            }
            $this->activity->company(ActivityEvent::TaskCreated, $actorId, 'task', $task->id);
            $this->addPeople($task, $assignees, $actorId);

            return $task;
        });
    }

    /**
     * @param  array<string, string|null>  $changes  columns of Task::EDITABLE
     * @param  list<string>|null  $assignees  the new list of people, or null to leave them as they are
     */
    public function update(Task $task, array $changes, ?array $assignees, string $actorId): Task
    {
        $changes = array_intersect_key($changes, array_flip(Task::EDITABLE));
        $projectId = array_key_exists('project_id', $changes) ? $changes['project_id'] : $task->project_id;
        if (array_key_exists('project_id', $changes) && $changes['project_id'] !== $task->project_id) {
            $this->checkProject($projectId, true);
        }
        $current = $task->assigneeIds();
        $next = $assignees === null ? $current : array_values(array_unique($assignees));
        // Each person on the task must see its project: the newly added always; everyone when the
        // project changes (K2).
        $this->checkAssignees($projectId, $projectId !== $task->project_id ? $next : array_values(array_diff($next, $current)));

        return DB::transaction(function () use ($task, $changes, $current, $next, $actorId): Task {
            $task->fill($changes);
            $dirty = array_keys($task->getDirty());
            if (in_array('due_on', $dirty, true)) {
                TaskAssignee::query()->where('task_id', $task->id)->update(['due_notice_sent_on' => null]);
            }
            if (in_array('project_id', $dirty, true)) {
                TaskAssignee::query()->where('task_id', $task->id)->update(['access_lost_notified_on' => null]);
            }
            if ($dirty !== []) {
                $task->save();
            }
            $names = ['title' => 'title', 'description' => 'description', 'due_on' => 'due_on', 'priority' => 'priority', 'project_id' => 'project'];
            $fields = array_values(array_unique(array_filter(array_map(fn (string $c) => $names[$c] ?? null, $dirty))));
            if ($fields !== []) {
                $this->activity->company(ActivityEvent::TaskUpdated, $actorId, 'task', $task->id, ['fields' => $fields]);
            }
            $removed = array_values(array_diff($current, $next));
            if ($removed !== []) {
                TaskAssignee::query()->where('task_id', $task->id)->whereIn('user_id', $removed)->delete();
                $this->activity->company(ActivityEvent::TaskReassigned, $actorId, 'task', $task->id);
            }
            $this->addPeople($task, array_values(array_diff($next, $current)), $actorId);
            $task->unsetRelation('assignees');

            return $task;
        });
    }

    /**
     * Put people on a task: one row each, one activity row each, and each is told (never the actor).
     *
     * @param  list<string>  $userIds
     */
    private function addPeople(Task $task, array $userIds, string $actorId): void
    {
        foreach ($userIds as $userId) {
            TaskAssignee::query()->create(['task_id' => $task->id, 'user_id' => $userId]);
            $this->activity->company(ActivityEvent::TaskReassigned, $actorId, 'task', $task->id, ['person' => $userId]);
            if ($userId !== $actorId) {
                $this->notifications->notify(NotificationType::TaskAssigned, $userId, $actorId, $task->company_id, ['task' => $task->id]);
            }
        }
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

    /** A comment; every assignee and the creator are told (never the commenter, P4 = A). */
    public function comment(Task $task, string $body, string $actorId): TaskComment
    {
        return DB::transaction(function () use ($task, $body, $actorId): TaskComment {
            $comment = TaskComment::query()->create(['task_id' => $task->id, 'author_id' => $actorId, 'body' => $body]);
            foreach (array_unique(array_filter([...$task->assigneeIds(), $task->created_by], fn ($id) => is_string($id) && $id !== $actorId)) as $userId) {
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

    /** @param  list<string>  $assignees */
    private function checkAssignees(?string $projectId, array $assignees): void
    {
        if (count($assignees) > Task::MAX_ASSIGNEES) {
            throw ValidationException::withMessages(['assigneeIds' => __('tasks.validation.too_many_assignees', ['max' => Task::MAX_ASSIGNEES])]);
        }
        foreach ($assignees as $i => $userId) {
            if (! $this->tasks->assignable($projectId, $userId)) {
                throw ValidationException::withMessages(["assigneeIds.$i" => __('tasks.validation.assignee_cannot_see')]);
            }
        }
    }
}
