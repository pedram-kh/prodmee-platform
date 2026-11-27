<?php

namespace App\Domain\Greenlight\Services;

/** The greenlight's lists and limits from config/prodmee/greenlight.php, typed (P3). */
final class Rules
{
    /** @return list<string> */
    public static function stages(): array
    {
        return self::list('stages');
    }

    /** @return list<string> */
    public static function quadrants(): array
    {
        return self::list('quadrants');
    }

    /** @return list<string> */
    public static function checklist(): array
    {
        return self::list('checklist');
    }

    /** @return list<string> */
    public static function documentsProvided(): array
    {
        return self::list('documents_provided');
    }

    /** @return list<string> */
    public static function committeeStages(): array
    {
        return self::list('committee_stages');
    }

    /** The stage after this one, or null after the committee. */
    public static function next(string $stage): ?string
    {
        $stages = self::stages();
        $at = array_search($stage, $stages, true);

        return $at === false ? null : ($stages[$at + 1] ?? null);
    }

    /** Whether stage `$a` comes at or before stage `$b`. */
    public static function atOrBefore(string $a, string $b): bool
    {
        $stages = self::stages();

        return (int) array_search($a, $stages, true) <= (int) array_search($b, $stages, true);
    }

    public static function int(string $key): int
    {
        $value = config("prodmee.greenlight.$key");

        return is_int($value) ? $value : 0;
    }

    /** @return list<string> */
    private static function list(string $key): array
    {
        $value = config("prodmee.greenlight.$key");

        return is_array($value) ? array_values(array_filter($value, 'is_string')) : [];
    }
}
