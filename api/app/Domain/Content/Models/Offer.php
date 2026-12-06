<?php

namespace App\Domain\Content\Models;

use App\Domain\Content\Enums\DealType;
use App\Domain\Content\Enums\FreezeReason;
use App\Domain\Content\Enums\OfferStatus;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A company's offer on a story (P4 run 2, P6 = A; 03 §9). Scope C. Deal type, exclusivity and the
 * window are fixed when it is made; `terms` are the ones in force (the latest offer, counter or
 * revision); the thread keeps every step. The writer reads it through tenancy X1 and answers it
 * inside setter S10.
 *
 * @property string $id
 * @property string $company_id
 * @property string $story_id
 * @property string|null $created_by
 * @property DealType $deal_type
 * @property bool $exclusive
 * @property int $term_months
 * @property list<array{label: string, value: string}> $terms
 * @property OfferStatus $status
 * @property OfferStatus|null $frozen_from
 * @property FreezeReason|null $frozen_reason
 * @property string|null $frozen_by_offer_id
 * @property Carbon|null $accepted_at
 * @property string|null $project_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Story $story
 */
class Offer extends Model
{
    use BelongsToCompany, HasUuids;

    protected $fillable = ['story_id', 'created_by', 'deal_type', 'exclusive', 'term_months', 'terms'];

    protected $attributes = ['status' => 'awaiting_writer'];

    protected function casts(): array
    {
        return [
            'deal_type' => DealType::class,
            'exclusive' => 'boolean',
            'term_months' => 'integer',
            'terms' => 'array',
            'status' => OfferStatus::class,
            'frozen_from' => OfferStatus::class,
            'frozen_reason' => FreezeReason::class,
            'accepted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Story, $this> */
    public function story(): BelongsTo
    {
        return $this->belongsTo(Story::class);
    }

    /** @return HasMany<OfferMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(OfferMessage::class)->orderBy('created_at')->orderBy('id');
    }
}
