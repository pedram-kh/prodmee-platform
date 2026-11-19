<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A contact on a project's distribution list (P2-05, DB-5, DB-7, DB-8): the owner company only; the
 * email is optional. Removal is soft.
 *
 * @property string $id
 * @property string $company_id
 * @property string $project_id
 * @property string $name
 * @property string|null $email
 * @property string $audience_group
 * @property string|null $created_by
 * @property string|null $deleted_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 */
class DistributionContact extends Model
{
    use BelongsToCompany, HasUuids, SoftDeletes;

    protected $fillable = ['project_id', 'name', 'email', 'audience_group', 'created_by'];
}
