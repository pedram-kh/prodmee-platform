<?php

namespace App\Domain\Tenancy\Services;

use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanySettings;
use App\Domain\Tenancy\Queries\MyCompanies;

/**
 * Companies, as other domains may read them (STANDARDS §5.1). `companies` is a platform-level table
 * (no company_id), so listing ids is not a cross-tenant read; a caller that then works inside each
 * company names it explicitly with CurrentCompany::runAs (setter S3).
 */
final class Companies
{
    /**
     * Every company id, oldest first.
     *
     * @return list<string>
     */
    public function ids(): array
    {
        /** @var list<string> $ids */
        $ids = Company::query()->orderBy('created_at')->orderBy('id')->pluck('id')->all();

        return $ids;
    }

    /**
     * Company names by id (a platform table: no company scope involved).
     *
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    public function names(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        /** @var array<string, string> $names */
        $names = Company::query()->whereIn('id', array_values(array_unique($ids)))->pluck('name', 'id')->all();

        return $names;
    }

    /**
     * The current company's Sícala settings (P1-06, D9, D10): null means the platform default. Read
     * inside the current company (the company scope applies).
     *
     * @return array{model: string|null, capMicros: int|null}
     */
    public function aiSettings(): array
    {
        $settings = CompanySettings::query()->first();

        return ['model' => $settings?->ai_model, 'capMicros' => $settings?->ai_monthly_cap_micros];
    }

    /**
     * The person's active companies with their role (allowlist row X10, the switcher's query), for
     * Sícala's context block (P1-06, C6).
     *
     * @return list<array{id: string, name: string, role: string}>
     */
    public function membershipsOf(string $userId): array
    {
        return array_map(
            fn (array $c): array => ['id' => $c['id'], 'name' => $c['name'], 'role' => $c['role']],
            app(MyCompanies::class)->for($userId),
        );
    }
}
