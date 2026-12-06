<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A task (CH-010 T2): a title, its people (CH-011 X3: one or more of the company's people, in
 * `task_assignees`), an optional project, a due date, a priority and one of four statuses; comments.
 * Who sees it: TaskAccess. `assignee_id` is the old single assignee: no longer read or written
 * (TD-103).
 *
 * @property string $id
 * @property string $company_id
 * @property string $title
 * @property string|null $description
 * @property string|null $assignee_id
 * @property string|null $project_id
 * @property Carbon|null $due_on
 * @property string $priority
 * @property string $status
 * @property Carbon|null $completed_at
 * @property Carbon|null $due_notice_sent_on
 * @property Carbon|null $assignee_access_lost_notified_on
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Project|null $project
 * @property-read Collection<int, TaskAssignee> $assignees
 */
class Task extends Model
{
    use BelongsToCompany, HasUuids, SoftDeletes;

    /** T2: fixed in this chunk (custom columns are TD-090). */
    public const STATUSES = ['todo', 'in_progress', 'review', 'done'];

    public const PRIORITIES = ['high', 'medium', 'low'];

    /** The fields a person edits (ManageTasks::update). */
    public const EDITABLE = ['title', 'description', 'project_id', 'due_on', 'priority'];

    /** CH-011 X3: at most this many people on one task. */
    public const MAX_ASSIGNEES = 20;

    protected $fillable = ['title', 'description', 'project_id', 'due_on', 'priority', 'status', 'created_by'];

    protected $attributes = ['priority' => 'medium', 'status' => 'todo'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'due_on' => 'date',
            'completed_at' => 'datetime',
            'due_notice_sent_on' => 'date',
            'assignee_access_lost_notified_on' => 'date',
        ];
    }

    /** @return HasMany<TaskAssignee, $this> */
    public function assignees(): HasMany
    {
        return $this->hasMany(TaskAssignee::class);
    }

    /**
     * The tasks this person is on (CH-011 X3), through `task_assignees` (company-led index).
     *
     * @param  Builder<Task>  $query
     */
    public function scopeAssignedTo(Builder $query, string $userId): void
    {
        self::assignedToIds($query, [$userId]);
    }

    /**
     * The tasks any of these people is on.
     *
     * @param  Builder<Task>  $query
     * @param  list<string>  $userIds
     */
    public function scopeAssignedToAny(Builder $query, array $userIds): void
    {
        self::assignedToIds($query, $userIds);
    }

    /**
     * K6 (CH-011): the people's task ids first, once (an ARRAY subquery: one InitPlan through the
     * company-led index of `task_assignees`), then `tasks` by primary key. A join, IN or EXISTS let
     * Postgres hash every task of the company instead (a sequential scan; TaskQueryPlanTest). The SQL
     * is fixed text; the current company (fail closed) and the ids are bound values.
     *
     * @param  Builder<Task>  $query
     * @param  list<string>  $userIds
     */
    private static function assignedToIds(Builder $query, array $userIds): void
    {
        $ids = array_values(array_filter($userIds, fn (string $id) => Str::isUuid($id)));
        $query->whereRaw(
            'tasks.id = any(array(select task_assignees.task_id from task_assignees where task_assignees.company_id = ? and task_assignees.user_id = any(?::uuid[])))',
            [app(CurrentCompany::class)->require(), '{'.implode(',', $ids).'}'],
        );
    }

    /** @return list<string> the people on this task (loaded if not yet) */
    public function assigneeIds(): array
    {
        return array_values(array_map(fn (TaskAssignee $a) => $a->user_id, $this->assignees->all()));
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }
}
