<?php

namespace App\Domain\Identity\Enums;

/** Locales the data model allows; only ACTIVE ones have complete translations today. */
enum Locale: string
{
    case En = 'en';
    case Es = 'es';
    case Pt = 'pt';
    case Fr = 'fr';

    /** @return list<string> */
    public static function active(): array
    {
        return [self::En->value, self::Es->value];
    }
}
