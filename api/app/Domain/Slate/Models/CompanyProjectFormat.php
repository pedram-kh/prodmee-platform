<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;

/** A company's own project format (P2-01, C7): scope C. */
class CompanyProjectFormat extends ProjectOption
{
    use BelongsToCompany;

    protected $table = 'company_project_formats';

    public static function kind(): string
    {
        return 'format';
    }
}
