<?php

namespace App\Domain\Content\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An access request (P4 run 2, P4 = A), for the writer: who asked (company and person), when, the
 * confidentiality note's tick, and the answer.
 *
 * @property-read AccessRequestView $resource
 */
final class AccessRequestResource extends JsonResource
{
    /**
     * @return array{id: string, storyId: string, status: string, companyName: string, requesterName: string|null, acknowledgedAt: string, decidedAt: string|null, createdAt: string|null}
     */
    public function toArray(Request $request): array
    {
        $r = $this->resource->request;

        return [
            'id' => (string) $r->id,
            'storyId' => (string) $r->story_id,
            'status' => $r->status->value,
            'companyName' => $this->resource->companyName,
            'requesterName' => $this->resource->requesterName,
            'acknowledgedAt' => $r->acknowledged_at->toIso8601ZuluString(),
            'decidedAt' => $r->decided_at?->toIso8601ZuluString(),
            'createdAt' => $r->created_at?->toIso8601ZuluString(),
        ];
    }
}
