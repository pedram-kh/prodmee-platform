<?php

namespace App\Domain\Greenlight\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A seat on the company's greenlight committee (P3): an active owner, admin or member who votes at Quadrant and Committee.
 *
 * @property string $id
 * @property string $company_id
 * @property string $user_id
 * @property string|null $added_by
 * @property Carbon $created_at
 */
class CommitteeMember extends Model
{
    use BelongsToCompany, HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'greenlight_committee_members';

    protected $fillable = ['user_id', 'added_by'];
}
