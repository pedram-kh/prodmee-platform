<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A name on a project's talent shortlist (P2-05, QB1 = B, QB12 = B): a director, cast member or
 * producer being approached; `source` is `person` or `ai` (P2-06). Removal is soft.
 *
 * @property string $id
 * @property string $company_id
 * @property string $project_id
 * @property string $category
 * @property string $name
 * @property string|null $role
 * @property string $status
 * @property string|null $note
 * @property string $source
 * @property int $position
 * @property string|null $added_as_company_id
 * @property string|null $created_by
 * @property string|null $deleted_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 */
class TalentCandidate extends Model
{
    use BelongsToCompany, HasUuids, SoftDeletes;

    protected $fillable = ['project_id', 'category', 'name', 'role', 'status', 'note', 'source', 'position', 'added_as_company_id', 'created_by'];
}
