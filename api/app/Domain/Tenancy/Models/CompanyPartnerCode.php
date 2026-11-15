<?php

namespace App\Domain\Tenancy\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A company's partner code (P2-02 half 2, D7, P5 = A): one per company, found by its HMAC, shown again
 * to the company's owners and admins from its encrypted copy.
 *
 * @property string $id
 * @property string $company_id
 * @property string $code_hmac
 * @property string $code_encrypted
 * @property string|null $rotated_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class CompanyPartnerCode extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['code_hmac', 'code_encrypted', 'rotated_by'];

    protected $hidden = ['code_hmac', 'code_encrypted'];
}
