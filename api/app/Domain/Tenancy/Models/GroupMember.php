<?php

namespace App\Domain\Tenancy\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A person in a group (CH-008, G2): an owner, admin or member of the group's company.
 *
 * @property string $id
 * @property string $company_id
 * @property string $group_id
 * @property string $user_id
 * @property string|null $added_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class GroupMember extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['group_id', 'user_id', 'added_by'];
}
