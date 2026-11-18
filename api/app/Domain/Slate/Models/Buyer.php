<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A company's buyer (P2-04, QA2, DA-T12): a platform, broadcaster or distributor, with one contact.
 * Removal is soft (STANDARDS §2.5).
 *
 * @property string $id
 * @property string $company_id
 * @property string $platform
 * @property string|null $contact
 * @property string|null $contact_role
 * @property string|null $territory
 * @property string|null $notes
 * @property string|null $created_by
 * @property string|null $deleted_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 */
class Buyer extends Model
{
    use BelongsToCompany, HasUuids, SoftDeletes;

    protected $fillable = ['platform', 'contact', 'contact_role', 'territory', 'notes', 'created_by'];
}
