<?php

namespace App\Domain\Content\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A company's interest in a story (P5 = A): one row per company, written by its first access request
 * or offer. Scope C; the writer sees only the count (tenancy X2).
 *
 * @property string $id
 * @property string $company_id
 * @property string $story_id
 * @property string|null $user_id
 * @property Carbon $created_at
 */
class StoryInterest extends Model
{
    use BelongsToCompany, HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'story_interest';

    protected $fillable = ['story_id', 'user_id'];
}
