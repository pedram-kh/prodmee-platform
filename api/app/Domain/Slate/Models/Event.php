<?php

namespace App\Domain\Slate\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A calendar event (CH-010 T4): a title, a type (P10), an optional project, all-day dates or a timed
 * span (UTC instants), invitees. Who sees it: EventAccess (K1: without a project, its creator and its
 * invitees only).
 *
 * @property string $id
 * @property string $company_id
 * @property string $title
 * @property string $type
 * @property string|null $project_id
 * @property bool $all_day
 * @property Carbon|null $starts_on
 * @property Carbon|null $ends_on
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Project|null $project
 */
class Event extends Model
{
    use BelongsToCompany, HasUuids, SoftDeletes;

    /** P10 = A: the six types; each has a colour token on the web. */
    public const TYPES = ['meeting', 'shoot', 'deadline', 'delivery', 'callback', 'other'];

    protected $fillable = ['title', 'type', 'project_id', 'all_day', 'starts_on', 'ends_on', 'starts_at', 'ends_at', 'created_by'];

    protected $attributes = ['type' => 'other', 'all_day' => false];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'all_day' => 'boolean',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /** @return HasMany<EventInvitee, $this> */
    public function invitees(): HasMany
    {
        return $this->hasMany(EventInvitee::class);
    }
}
