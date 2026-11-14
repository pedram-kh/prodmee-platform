<?php

namespace App\Domain\Sicala\Models;

use App\Support\Tenancy\BelongsToCompany;

/**
 * @property string $company_id
 */
class CompanyMessage extends Message
{
    use BelongsToCompany;

    protected $table = 'company_ai_messages';
}
