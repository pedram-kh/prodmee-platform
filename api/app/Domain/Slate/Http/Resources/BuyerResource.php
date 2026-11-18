<?php

namespace App\Domain\Slate\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A buyer (P2-04). `pitchCount` counts only the pitches the person may see (QA2); `can.delete`:
 * owners and admins (QA11).
 *
 * @property-read BuyerView $resource
 */
final class BuyerResource extends JsonResource
{
    /** @return array{id: string, platform: string, contact: string|null, contactRole: string|null, territory: string|null, notes: string|null, pitchCount: int, can: array{edit: bool, delete: bool}} */
    public function toArray(Request $request): array
    {
        $v = $this->resource;
        $b = $v->buyer;

        return [
            'id' => $b->id,
            'platform' => $b->platform,
            'contact' => $b->contact,
            'contactRole' => $b->contact_role,
            'territory' => $b->territory,
            'notes' => $b->notes,
            'pitchCount' => $v->pitchCount,
            'can' => ['edit' => true, 'delete' => $v->canDelete],
        ];
    }
}
