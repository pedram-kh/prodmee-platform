<?php

namespace App\Domain\Slate\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A pending co-production invitation, as the partner's owners and admins see it before deciding
 * (P2-02 half 2, C9): exactly these keys; nothing else of the project.
 *
 * @property-read PartnerInvitationView $resource
 */
final class PartnerInvitationResource extends JsonResource
{
    /** @return array{id: string, ownerCompany: array{id: string, name: string}, projectTitle: string, invitedBy: array{id: string, name: string}|null, access: string, invitedAt: string} */
    public function toArray(Request $request): array
    {
        $i = $this->resource;

        return [
            'id' => $i->id,
            'ownerCompany' => $i->ownerCompany,
            'projectTitle' => $i->projectTitle,
            'invitedBy' => $i->invitedBy,
            'access' => $i->access,
            'invitedAt' => $i->invitedAt,
        ];
    }
}
