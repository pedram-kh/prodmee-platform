<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A task (CH-010 T2): a title, an assignee (one of the company's people), an optional project, a
 * due date, a priority and one of four statuses; comments. Who sees it: TaskAccess.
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
 */
class Task extends Model
{
    use BelongsToCompany, HasUuids, SoftDeletes;

    /** T2: fixed in this chunk (custom columns are TD-090). */
    public const STATUSES = ['todo', 'in_progress', 'review', 'done'];

    public const PRIORITIES = ['high', 'medium', 'low'];

    /** The fields a person edits (ManageTasks::update). */
    public const EDITABLE = ['title', 'description', 'assignee_id', 'project_id', 'due_on', 'priority'];

    protected $fillable = ['title', 'description', 'assignee_id', 'project_id', 'due_on', 'priority', 'status', 'created_by'];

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

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }
}
