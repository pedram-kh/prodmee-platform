<?php

namespace App\Domain\Greenlight\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One person's score (strong, ok, weak) and note on one of a pipeline's four quadrants (P3 walk, D1). `user_id` null: an erased account ("Deleted user").
 *
 * @property string $id
 * @property string $company_id
 * @property string $greenlight_id
 * @property string $quadrant
 * @property string|null $score
 * @property string|null $note
 * @property string|null $user_id
 * @property Carbon $updated_at
 */
class GreenlightQuadrantScore extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['greenlight_id', 'quadrant', 'user_id', 'score', 'note'];
}
