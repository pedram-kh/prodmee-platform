<?php

namespace App\Domain\Content\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One step of a deal's thread (P4 run 2, P6, P9): offer, counter, revised, accept, decline,
 * withdraw, and Prodmee's freeze and resume notes. Scope C, the offer's company. Never edited.
 *
 * @property string $id
 * @property string $company_id
 * @property string $offer_id
 * @property string $side producer, writer or prodmee
 * @property string|null $author_id
 * @property string $kind
 * @property list<array{label: string, value: string}>|null $terms
 * @property string|null $note
 * @property string|null $reason optioned, unpublished or withdrawn (freeze and resume only)
 * @property Carbon $created_at
 */
class OfferMessage extends Model
{
    use BelongsToCompany, HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['offer_id', 'side', 'author_id', 'kind', 'terms', 'note', 'reason'];

    protected function casts(): array
    {
        return ['terms' => 'array', 'created_at' => 'datetime'];
    }

    /** Setter S10: a message names its story through its offer (read in the same company). */
    public function writerStoryOfRow(): ?string
    {
        $story = Offer::query()->whereKey($this->offer_id)->value('story_id');

        return is_string($story) ? $story : null;
    }
}
