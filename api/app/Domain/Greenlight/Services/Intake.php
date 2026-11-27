<?php

namespace App\Domain\Greenlight\Services;

/**
 * The intake form's keys and its one completeness rule (P3, I4; prototype L6071–L6086): complete
 * when the six required answers are not blank. Nothing checks a format ("TBD" counts), as in the
 * prototype.
 */
final class Intake
{
    /** @return list<string> every key of the form, in its order */
    public static function keys(): array
    {
        $intake = (array) config('prodmee.greenlight.intake');
        $keys = [];
        foreach (['business', 'business_text', 'finance', 'finance_text'] as $group) {
            foreach ((array) ($intake[$group] ?? []) as $key) {
                if (is_string($key)) {
                    $keys[] = $key;
                }
            }
        }

        return $keys;
    }

    /** @return list<string> the keys answered in a text area (longer answers) */
    public static function textKeys(): array
    {
        $intake = (array) config('prodmee.greenlight.intake');

        return array_values(array_filter([...(array) ($intake['business_text'] ?? []), ...(array) ($intake['finance_text'] ?? [])], 'is_string'));
    }

    /** @return list<string> */
    public static function required(): array
    {
        return array_values(array_filter((array) config('prodmee.greenlight.intake.required'), 'is_string'));
    }

    /** @param  array<string, string>  $fields */
    public static function done(array $fields): int
    {
        return count(array_filter(self::required(), fn (string $k) => trim($fields[$k] ?? '') !== ''));
    }

    /** @param  array<string, string>  $fields */
    public static function complete(array $fields): bool
    {
        return self::done($fields) === count(self::required());
    }
}
