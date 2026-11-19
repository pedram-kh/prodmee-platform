<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A link on a project (P2-01, D7).
 *
 * @property string $id
 * @property string $company_id
 * @property string $project_id
 * @property string|null $label
 * @property string $url
 * @property int $position
 * @property string|null $collection
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 */
class ProjectLink extends Model
{
    use BelongsToCompany, HasUuids, SoftDeletes;

    protected $fillable = ['project_id', 'label', 'url', 'position', 'collection', 'created_by'];
}
