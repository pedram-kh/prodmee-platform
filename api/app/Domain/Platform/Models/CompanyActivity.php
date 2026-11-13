<?php

namespace App\Domain\Platform\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Support\Carbon;

/**
 * A company's audit row (scope C, fail-closed company scope).
 *
 * @property string $id
 * @property string $company_id
 * @property string|null $actor_id
 * @property string $event
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property array<string, mixed> $properties
 * @property Carbon $created_at
 */
class CompanyActivity extends ActivityRecord
{
    use BelongsToCompany;

    protected $table = 'company_activity';
}
