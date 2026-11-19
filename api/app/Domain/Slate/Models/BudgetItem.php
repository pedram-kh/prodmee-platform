<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A line of a budget department (P2-05, DB-3 = A): budgeted and spent in minor units of the plan's
 * currency, never negative. Removal is soft.
 *
 * @property string $id
 * @property string $company_id
 * @property string $project_id
 * @property string $category_id
 * @property string $label
 * @property int $budget_minor
 * @property int $spent_minor
 * @property int $position
 * @property string|null $created_by
 * @property string|null $deleted_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 */
class BudgetItem extends Model
{
    use BelongsToCompany, HasUuids, SoftDeletes;

    protected $fillable = ['project_id', 'category_id', 'label', 'budget_minor', 'spent_minor', 'position', 'created_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['budget_minor' => 'integer', 'spent_minor' => 'integer'];
    }
}
