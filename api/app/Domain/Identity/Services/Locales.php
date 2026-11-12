<?php

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Enums\Locale;

/** The interface languages, for other domains (STANDARDS §5.1). */
final class Locales
{
    /** @return list<string> the locales with complete translations (en, es) */
    public static function active(): array
    {
        return Locale::active();
    }
}
