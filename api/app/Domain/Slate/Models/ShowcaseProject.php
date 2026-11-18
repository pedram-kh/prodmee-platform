<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A project in a showcase (P2-04), in order. An association, removed outright (C2).
 *
 * @property string $id
 * @property string $company_id
 * @property string $showcase_id
 * @property string $project_id
 * @property int $position
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class ShowcaseProject extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['showcase_id', 'project_id', 'position'];
}
