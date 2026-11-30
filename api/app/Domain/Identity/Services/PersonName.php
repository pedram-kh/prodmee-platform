<?php

namespace App\Domain\Identity\Services;

/**
 * The one name rule (CH-007 F5, Pedram 2026-11-30): a person is shown by their profile's display
 * name when it is set, otherwise by their account name. Every screen gets the name from the server
 * through this rule (Accounts, Profiles, the signed-in user); only the platform admin console also
 * shows the account name.
 */
final class PersonName
{
    public static function pick(?string $displayName, string $accountName): string
    {
        $shown = $displayName === null ? '' : trim($displayName);

        return $shown === '' ? $accountName : $shown;
    }
}
