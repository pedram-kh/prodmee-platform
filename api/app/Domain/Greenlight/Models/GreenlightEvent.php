<?php

namespace App\Domain\Greenlight\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The decision log of a pipeline (P3, P10 = A): append-only (the database refuses a change).
 *
 * @property string $id
 * @property string $company_id
 * @property string $greenlight_id
 * @property string $stage
 * @property int $round
 * @property string $event
 * @property array<string, int|bool>|null $tally
 * @property string|null $note
 * @property string|null $actor_id
 * @property Carbon $created_at
 */
class GreenlightEvent extends Model
{
    use BelongsToCompany, HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['greenlight_id', 'stage', 'round', 'event', 'tally', 'note', 'actor_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['round' => 'integer', 'tally' => 'array'];
    }
}
