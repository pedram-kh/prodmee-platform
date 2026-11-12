<?php

namespace App\Domain\Tenancy\Http\Resources;

use App\Domain\Identity\Services\AccountRef;
use App\Domain\Tenancy\Models\Membership;

/** A membership with its account's name and email, read through Identity's service (P1 = A). */
final readonly class MemberView
{
    public function __construct(public Membership $membership, public ?AccountRef $account) {}
}
