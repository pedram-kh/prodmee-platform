<?php

namespace App\Domain\Content\Enums;

/** The six kinds of deal (P6 = A; 03 §9; the prototype's DEAL_TYPES). */
enum DealType: string
{
    case Option = 'option';
    case Buyout = 'buyout';
    case Shopping = 'shopping';
    case Development = 'development';
    case WritingFee = 'writing_fee';
    case ProfitShare = 'profit_share';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $t) => $t->value, self::cases());
    }
}
