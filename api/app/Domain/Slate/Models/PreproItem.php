<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * An item of a pre-production list (P2-05, QB3 = B, C4): cast, crew, a location or equipment, with an
 * optional cost in minor units of the project's budget currency. Removal is soft.
 *
 * @property string $id
 * @property string $company_id
 * @property string $project_id
 * @property string $list
 * @property string $name
 * @property string|null $detail
 * @property int|null $cost_minor
 * @property int $position
 * @property string|null $added_as_company_id
 * @property string|null $created_by
 * @property string|null $deleted_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 */
class PreproItem extends Model
{
    use BelongsToCompany, HasUuids, SoftDeletes;

    protected $fillable = ['project_id', 'list', 'name', 'detail', 'cost_minor', 'position', 'added_as_company_id', 'created_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['cost_minor' => 'integer'];
    }
}
