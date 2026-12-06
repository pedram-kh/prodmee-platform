<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One person on a task (CH-011 X3). Per person: the last "due tomorrow" notice (K5) and the lost-access
 * notice to the creator (K2).
 *
 * @property string $id
 * @property string $company_id
 * @property string $task_id
 * @property string $user_id
 * @property Carbon|null $due_notice_sent_on
 * @property Carbon|null $access_lost_notified_on
 * @property Carbon|null $created_at
 */
class TaskAssignee extends Model
{
    use BelongsToCompany, HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['task_id', 'user_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['due_notice_sent_on' => 'date', 'access_lost_notified_on' => 'date'];
    }
}
