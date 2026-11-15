<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A partner's own person on a shared project (P2-02 half 2, D9, P16 = B): owned by the partner
 * company; gives access only while the partnership is active.
 *
 * @property string $id
 * @property string $company_id
 * @property string $partnership_id
 * @property string $user_id
 * @property string|null $added_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class PartnerProjectMember extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['partnership_id', 'user_id', 'added_by'];
}
