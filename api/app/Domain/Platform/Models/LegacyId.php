<?php

namespace App\Domain\Platform\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One old-platform row and what the import made of it (LEGACY-01; scope C, the import company).
 *
 * @property string $id
 * @property string $company_id
 * @property string $legacy_table
 * @property string $legacy_id
 * @property string $new_table
 * @property string $new_id
 * @property string $source_export
 * @property Carbon $created_at
 */
class LegacyId extends Model
{
    use BelongsToCompany, HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'legacy_id_map';

    protected $fillable = ['legacy_table', 'legacy_id', 'new_table', 'new_id', 'source_export'];
}
