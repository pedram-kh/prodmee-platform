<?php

namespace App\Domain\Sicala\Models;

use App\Support\Tenancy\BelongsToCompany;

/**
 * A provider call in a company conversation (scope C), billed to the company.
 *
 * @property string $company_id
 */
class CompanyUsageEvent extends UsageEvent
{
    use BelongsToCompany;

    protected $table = 'company_usage_events';
}
