<?php

namespace App\Domain\Slate\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A partnership as the owner company sees it (P2-02 half 2, D7, P6 = A): the partner company is named
 * only once it has accepted (never on a pending, withdrawn-before-answer or declined invitation).
 *
 * @property-read PartnershipView $resource
 */
final class PartnershipResource extends JsonResource
{
    /** @return array{id: string, status: string, access: string, partner: array{id: string, name: string}|null, invitedAt: string, decidedAt: string|null, endedAt: string|null, endedBy: string|null} */
    public function toArray(Request $request): array
    {
        $v = $this->resource;
        $r = $v->row;

        return [
            'id' => $r->id,
            'status' => $r->status,
            'access' => $r->access,
            'partner' => $v->partnerName === null ? null : ['id' => $r->partner_company_id, 'name' => $v->partnerName],
            'invitedAt' => $r->created_at->toIso8601ZuluString(),
            'decidedAt' => $r->decided_at?->toIso8601ZuluString(),
            'endedAt' => $r->ended_at?->toIso8601ZuluString(),
            'endedBy' => $r->ended_by,
        ];
    }
}
