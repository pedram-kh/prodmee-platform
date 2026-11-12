<?php

namespace App\Domain\Tenancy\Models;

use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user's role in one company (`company_user`, 03-DATA-MODEL §3). Company-owned.
 *
 * @property string $id
 * @property string $company_id
 * @property string $user_id
 * @property CompanyRole $role
 * @property string|null $job_title
 * @property MembershipStatus $status
 */
class Membership extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'company_user';

    protected $fillable = ['company_id', 'user_id', 'role', 'job_title', 'status'];

    protected $attributes = ['status' => 'active'];

    protected function casts(): array
    {
        return ['role' => CompanyRole::class, 'status' => MembershipStatus::class];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function isActive(): bool
    {
        return $this->status === MembershipStatus::Active;
    }
}
