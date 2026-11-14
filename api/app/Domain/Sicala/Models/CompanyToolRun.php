<?php

namespace App\Domain\Sicala\Models;

use App\Support\Tenancy\BelongsToCompany;

/**
 * @property string $company_id
 */
class CompanyToolRun extends ToolRun
{
    use BelongsToCompany;

    protected $table = 'company_ai_tool_runs';
}
