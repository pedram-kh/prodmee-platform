<?php

namespace App\Domain\Tenancy\Models;

use App\Domain\Tenancy\Enums\CompanyStatus;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A company (03-DATA-MODEL §3). A platform table: no company_id, no tenancy scope; reached only
 * through the current company or an allowlisted query (tenancy.md).
 *
 * @property string $id
 * @property string $name
 * @property string $slug
 * @property CompanyStatus $status
 * @property string|null $created_by
 * @property string|null $logo_file_id
 * @property int|null $storage_quota_bytes
 */
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory, HasUuids;

    protected $fillable = ['name', 'slug', 'status', 'created_by'];

    protected $attributes = ['status' => 'active'];

    protected function casts(): array
    {
        return ['status' => CompanyStatus::class, 'storage_quota_bytes' => 'integer'];
    }

    /** @return HasMany<Membership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /** @return HasOne<CompanySettings, $this> */
    public function settings(): HasOne
    {
        return $this->hasOne(CompanySettings::class);
    }

    protected static function newFactory(): CompanyFactory
    {
        return CompanyFactory::new();
    }
}
