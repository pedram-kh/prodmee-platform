<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A group on a project (CH-008, G3): its live group's people are on the project as if added one by
 * one (OnProject decides; nothing else reads this table for access, C4).
 *
 * @property string $id
 * @property string $company_id
 * @property string $project_id
 * @property string $group_id
 * @property string|null $added_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class ProjectGroup extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['project_id', 'group_id', 'added_by'];
}
