<?php

namespace App\Support\Time;

use Carbon\CarbonImmutable;

/**
 * A person's own day (CH-010 P3, K5): "today", "tomorrow" and "overdue" are read in the person's IANA
 * time zone (`users.time_zone`); a person with none yet is read in UTC (and the profile says so).
 * Due dates are dates (the same calendar day for everyone); only "which day is it now" depends on the
 * zone.
 */
final class PersonTime
{
    public static function zone(?string $timeZone): string
    {
        return is_string($timeZone) && in_array($timeZone, timezone_identifiers_list(\DateTimeZone::ALL), true) ? $timeZone : 'UTC';
    }

    public static function now(?string $timeZone): CarbonImmutable
    {
        return CarbonImmutable::now(self::zone($timeZone));
    }

    /** Today's date (Y-m-d) where the person is. */
    public static function today(?string $timeZone): string
    {
        return self::now($timeZone)->toDateString();
    }
}
