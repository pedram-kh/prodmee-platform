<?php

namespace App\Domain\Tenancy\Services;

use App\Domain\Tenancy\Models\Company;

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
}
