<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;

/** A company's own project genre (P2-01, C7): scope C. */
class CompanyProjectGenre extends ProjectOption
{
    use BelongsToCompany;

    protected $table = 'company_project_genres';

    public static function kind(): string
    {
        return 'genre';
    }
}
