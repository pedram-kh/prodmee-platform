<?php

namespace App\Domain\Tenancy\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A live invitation of the current company. `inviterAllowed` is false when the inviter may no
 * longer grant this role (ruling C1): the link will not work until someone allowed re-sends it.
 *
 * @property-read InvitationView $resource
 */
final class InvitationResource extends JsonResource
{
    /** @return array{id: string, email: string, role: string, invitedBy: array{id: string, name: string}|null, expiresAt: string, expired: bool, lastSentAt: string|null, sendCount: int, inviterAllowed: bool} */
    public function toArray(Request $request): array
    {
        $view = $this->resource;
        $invitation = $view->invitation;

        return [
            'id' => $invitation->id,
            'email' => $invitation->email,
            'role' => $invitation->role->value,
            'invitedBy' => $view->inviter === null ? null : ['id' => $view->inviter->id, 'name' => $view->inviter->name],
            'expiresAt' => $invitation->expires_at->toIso8601ZuluString(),
            'expired' => $invitation->isExpired(),
            'lastSentAt' => $invitation->last_sent_at?->toIso8601ZuluString(),
            'sendCount' => $invitation->send_count,
            'inviterAllowed' => $view->inviterAllowed,
        ];
    }
}
