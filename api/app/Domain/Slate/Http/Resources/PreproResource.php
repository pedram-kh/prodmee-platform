<?php

namespace App\Domain\Slate\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A project's pre-production lists (P2-05, QB3 = B, C4): every item of cast, crew, locations and
 * equipment, by list then order. `costMinor` is null for every item when the person never sees money
 * (an external). `can.setCost` is false for a partner (C4). An item's `can.remove`: a partner only for
 * what its own people added.
 *
 * @property-read PreproView $resource
 */
final class PreproResource extends JsonResource
{
    /** @return array{currency: string|null, exponent: int, seesCosts: bool, items: list<array{id: string, list: string, name: string, detail: string|null, costMinor: int|null, can: array{remove: bool}}>, can: array{edit: bool, setCost: bool}} */
    public function toArray(Request $request): array
    {
        $v = $this->resource;

        return [
            'currency' => $v->seesCosts ? $v->currency : null,
            'exponent' => $v->exponent,
            'seesCosts' => $v->seesCosts,
            'items' => $v->items,
            'can' => ['edit' => $v->canEdit, 'setCost' => $v->canSetCost],
        ];
    }
}
