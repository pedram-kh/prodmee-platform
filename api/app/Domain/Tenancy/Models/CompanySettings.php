<?php

namespace App\Domain\Tenancy\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One row per company (03-DATA-MODEL §3; P3 = A: only the columns P1-02 uses). Company-owned.
 *
 * @property string $id
 * @property string $company_id
 * @property string $default_locale
 * @property string $default_currency
 * @property string|null $ai_model
 * @property int|null $ai_monthly_cap_micros
 * @property bool $calendar_feeds_allowed
 */
class CompanySettings extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'company_settings';

    protected $fillable = ['company_id', 'default_locale', 'default_currency', 'ai_model', 'ai_monthly_cap_micros'];

    protected $attributes = ['default_locale' => 'en', 'default_currency' => 'EUR', 'calendar_feeds_allowed' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['calendar_feeds_allowed' => 'boolean'];
    }
}
