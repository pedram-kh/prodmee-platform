<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A department of a budget plan (P2-05, DB-2 = B): optionally linked to one pre-production list,
 * whose costs are its linked line. Removal is soft.
 *
 * @property string $id
 * @property string $company_id
 * @property string $project_id
 * @property string $plan_id
 * @property string $name
 * @property int $position
 * @property string|null $linked_list
 * @property string|null $created_by
 * @property string|null $deleted_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 */
class BudgetCategory extends Model
{
    use BelongsToCompany, HasUuids, SoftDeletes;

    protected $fillable = ['project_id', 'plan_id', 'name', 'position', 'linked_list', 'created_by'];
}
