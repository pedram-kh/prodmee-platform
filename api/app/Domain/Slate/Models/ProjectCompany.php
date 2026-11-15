<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A partnership on a project (P2-02 half 2, D7, D8): owned by the owner company (`company_id`);
 * `partner_company_id` co-produces. `access` read or edit; `status` invited, active, declined or
 * removed. Never deleted.
 *
 * @property string $id
 * @property string $company_id
 * @property string $project_id
 * @property string $partner_company_id
 * @property string $access
 * @property string $status
 * @property string|null $ended_by
 * @property string|null $invited_by
 * @property string|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon|null $ended_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class ProjectCompany extends Model
{
    use BelongsToCompany, HasUuids;

    public const READ = 'read';

    public const EDIT = 'edit';

    protected $fillable = ['project_id', 'partner_company_id', 'access', 'status', 'invited_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['decided_at' => 'datetime', 'ended_at' => 'datetime'];
    }
}
