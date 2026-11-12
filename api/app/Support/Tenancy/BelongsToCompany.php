<?php

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Model;

/**
 * For every company-owned model (P1-02, D3; tenancy.md contract 2):
 * - queries are limited to the current company, and throw without one (CompanyScope);
 * - creating fills company_id from the current company and refuses a different one;
 * - company_id never changes after creation.
 *
 * Lives in Support, not in a domain, so every domain can use it (STANDARDS §5.1).
 *
 * @property string $company_id
 */
trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope(new CompanyScope);

        static::creating(function (Model $model): void {
            $current = app(CurrentCompany::class)->require();
            $given = $model->getAttribute('company_id');

            if ($given === null) {
                $model->setAttribute('company_id', $current);
            } elseif ($given !== $current) {
                throw new CompanyMismatch('A row cannot be created in another company than the current one.');
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('company_id')) {
                throw new CompanyMismatch('company_id cannot change.');
            }
        });
    }
}
