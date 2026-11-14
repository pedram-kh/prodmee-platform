<?php

namespace App\Domain\Sicala\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A company's own provider key (P1-06, D10; scope C). Encrypted at rest with APP_KEY; never in
 * toArray/JSON ($hidden), never returned by the API (last4 only), never logged (C3).
 *
 * @property string $id
 * @property string $company_id
 * @property string $provider
 * @property string $key_encrypted
 * @property string $last4
 * @property string $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class CompanyApiKey extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['company_id', 'provider', 'key_encrypted', 'last4', 'created_by'];

    protected $hidden = ['key_encrypted'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['key_encrypted' => 'encrypted'];
    }
}
