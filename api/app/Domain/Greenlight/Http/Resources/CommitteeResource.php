<?php

namespace App\Domain\Greenlight\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The company's greenlight committee (P3): its members in the order seated (`counts` false for someone
 * who no longer counts), the people owners and admins may seat, and whether the person manages it.
 *
 * @property-read CommitteeView $resource
 */
final class CommitteeResource extends JsonResource
{
    /** @return array{members: list<array{id: string|null, name: string, counts: bool}>, candidates: list<array{id: string|null, name: string, counts: bool}>, can: array{manage: bool}} */
    public function toArray(Request $request): array
    {
        return [
            'members' => $this->resource->members,
            'candidates' => $this->resource->candidates,
            'can' => ['manage' => $this->resource->manage],
        ];
    }
}
