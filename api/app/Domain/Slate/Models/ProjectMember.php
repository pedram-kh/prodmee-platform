<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A person on a project (P2-02, D2–D6). Whether they are a member or an external is their
 * membership's role, read when needed (P1 = A).
 *
 * @property string $id
 * @property string $company_id
 * @property string $project_id
 * @property string $user_id
 * @property string|null $added_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class ProjectMember extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['project_id', 'user_id', 'added_by'];
}
