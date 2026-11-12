<?php

namespace App\Domain\Tenancy\Enums;

/** `invited` is allowed by the data model but not written in P1-02 (P5 = A). */
enum MembershipStatus: string
{
    case Invited = 'invited';
    case Active = 'active';
    case Disabled = 'disabled';
}
