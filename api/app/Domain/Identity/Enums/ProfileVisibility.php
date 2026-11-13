<?php

namespace App\Domain\Identity\Enums;

/**
 * Who can see a profile (P1-04, P7 = A). Public: anyone signed in. Private: the owner, and members
 * of a company they are both active in, through the company route (externals excluded, C1).
 * Connections: phase 5; refused by validation until then.
 */
enum ProfileVisibility: string
{
    case Public = 'public';
    case Connections = 'connections';
    case Private = 'private';

    /** @return list<string> the values a person may choose today */
    public static function choosable(): array
    {
        return [self::Public->value, self::Private->value];
    }
}
