<?php

namespace App\Domain\Content\Models;

use App\Domain\Content\Enums\AccessStatus;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A company's request for a story's gated materials, and the writer's answer (P4 run 2, P4 = A).
 * Scope C. The writer reads it through tenancy X2 and answers it inside setter S10.
 *
 * @property string $id
 * @property string $company_id
 * @property string $story_id
 * @property string|null $requested_by
 * @property AccessStatus $status
 * @property Carbon $acknowledged_at
 * @property Carbon|null $decided_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Story $story
 */
class StoryAccessRequest extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['story_id', 'requested_by', 'status', 'acknowledged_at', 'decided_at'];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return ['status' => AccessStatus::class, 'acknowledged_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<Story, $this> */
    public function story(): BelongsTo
    {
        return $this->belongsTo(Story::class);
    }
}
