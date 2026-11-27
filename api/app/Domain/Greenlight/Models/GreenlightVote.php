<?php

namespace App\Domain\Greenlight\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A vote at a stage and round (P3): yes, no or abstain; changed until the stage is decided. `user_id` null: an erased account ("Deleted user").
 *
 * @property string $id
 * @property string $company_id
 * @property string $greenlight_id
 * @property string $stage
 * @property int $round
 * @property string|null $user_id
 * @property string $value
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class GreenlightVote extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['greenlight_id', 'stage', 'round', 'user_id', 'value'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['round' => 'integer'];
    }
}
