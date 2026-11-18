<?php

namespace App\Domain\Slate\Http\Resources;

use App\Domain\Slate\Models\Buyer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A buyer (P2-04). `pitchCount` counts only the pitches the person may see (QA2); `can.delete`:
 * owners and admins (QA11).
 *
 * @property-read Buyer $resource
 */
final class BuyerResource extends JsonResource
{
    public function __construct(Buyer $buyer, private readonly int $pitchCount = 0, private readonly bool $canDelete = false)
    {
        parent::__construct($buyer);
    }

    /** @return array{id: string, platform: string, contact: string|null, contactRole: string|null, territory: string|null, notes: string|null, pitchCount: int, can: array{edit: bool, delete: bool}} */
    public function toArray(Request $request): array
    {
        $b = $this->resource;

        return [
            'id' => $b->id,
            'platform' => $b->platform,
            'contact' => $b->contact,
            'contactRole' => $b->contact_role,
            'territory' => $b->territory,
            'notes' => $b->notes,
            'pitchCount' => $this->pitchCount,
            'can' => ['edit' => true, 'delete' => $this->canDelete],
        ];
    }
}
