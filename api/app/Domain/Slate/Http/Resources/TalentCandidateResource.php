<?php

namespace App\Domain\Slate\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A name on a project's talent shortlist (P2-05, QB1 = B). `source` is `person`, or `ai` for a
 * Sícala suggestion (shown "AI suggestion — verify"; P2-06 writes it). `can.remove`: a partner only
 * for the names its own people added.
 *
 * @property-read TalentCandidateView $resource
 */
final class TalentCandidateResource extends JsonResource
{
    /** @return array{id: string, category: string, name: string, role: string|null, status: string, note: string|null, source: string, can: array{edit: bool, remove: bool}} */
    public function toArray(Request $request): array
    {
        $c = $this->resource->candidate;

        return [
            'id' => $c->id,
            'category' => $c->category,
            'name' => $c->name,
            'role' => $c->role,
            'status' => $c->status,
            'note' => $c->note,
            'source' => $c->source,
            'can' => ['edit' => $this->resource->canEdit, 'remove' => $this->resource->canRemove],
        ];
    }
}
