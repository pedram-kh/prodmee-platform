<?php

namespace App\Domain\Tenancy\Http\Resources;

use App\Domain\Identity\Services\AccountRef;
use App\Domain\Identity\Services\ProfileCard;
use App\Domain\Tenancy\Models\Membership;

/**
 * A membership with its account's name and email and its profile card, read through Identity's
 * services (P1-02 P1 = A; P1-04 D8).
 */
final readonly class MemberView
{
    public function __construct(public Membership $membership, public ?AccountRef $account, public ?ProfileCard $card = null) {}
}
