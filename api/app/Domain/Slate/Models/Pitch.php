<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A pitch (P2-04, QA12, DA-T11): one project offered to one buyer. Removal is soft.
 *
 * @property string $id
 * @property string $company_id
 * @property string $project_id
 * @property string $buyer_id
 * @property string $status
 * @property Carbon|null $last_contact_on
 * @property string|null $next_step
 * @property Carbon|null $status_changed_at
 * @property string|null $created_by
 * @property string|null $deleted_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 */
class Pitch extends Model
{
    use BelongsToCompany, HasUuids, SoftDeletes;

    /** The six statuses, in the pipeline's order (vJul23 1855–1862). */
    public const STATUSES = ['preparing', 'sent', 'in_review', 'negotiation', 'closed', 'passed'];

    protected $fillable = ['project_id', 'buyer_id', 'status', 'last_contact_on', 'next_step', 'status_changed_at', 'created_by'];

    protected function casts(): array
    {
        return ['last_contact_on' => 'date', 'status_changed_at' => 'datetime'];
    }
}
