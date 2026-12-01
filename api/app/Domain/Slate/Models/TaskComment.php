<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A comment on a task (CH-010 T2), as a project's comment: removed = soft-deleted, with who removed it.
 *
 * @property string $id
 * @property string $company_id
 * @property string $task_id
 * @property string|null $author_id
 * @property string $body
 * @property string|null $deleted_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 */
class TaskComment extends Model
{
    use BelongsToCompany, HasUuids, SoftDeletes;

    protected $fillable = ['task_id', 'author_id', 'body'];
}
