<?php

namespace App\Domain\Tenancy\Http\Resources;

use App\Domain\Identity\Services\AccountRef;
use App\Domain\Tenancy\Models\Invitation;

/** An invitation with its inviter's name, and whether that inviter may still grant it (C1). */
final readonly class InvitationView
{
    public function __construct(public Invitation $invitation, public ?AccountRef $inviter, public bool $inviterAllowed) {}
}
