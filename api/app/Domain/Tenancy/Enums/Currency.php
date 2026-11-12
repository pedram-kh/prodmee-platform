<?php

namespace App\Domain\Tenancy\Enums;

/** Currencies a company may choose as its default (plan T5). Add one line to support another. */
enum Currency: string
{
    case EUR = 'EUR';
    case USD = 'USD';
    case GBP = 'GBP';
    case MXN = 'MXN';
    case COP = 'COP';
    case ARS = 'ARS';
    case CLP = 'CLP';
    case PEN = 'PEN';
    case BRL = 'BRL';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
