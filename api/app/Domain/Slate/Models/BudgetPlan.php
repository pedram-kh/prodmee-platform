<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A project's budget plan (P2-05, DB-1 = A, QB10 = A): one per project, made on its first write; its
 * currency is any of the company's, changed without converting.
 *
 * @property string $id
 * @property string $company_id
 * @property string $project_id
 * @property string $currency
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class BudgetPlan extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['project_id', 'currency', 'created_by'];
}
