<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A person invited to an event (CH-010 T5d). No accept or decline.
 *
 * @property string $id
 * @property string $company_id
 * @property string $event_id
 * @property string $user_id
 * @property string|null $invited_by
 * @property Carbon|null $created_at
 */
class EventInvitee extends Model
{
    use BelongsToCompany, HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['event_id', 'user_id', 'invited_by'];
}
