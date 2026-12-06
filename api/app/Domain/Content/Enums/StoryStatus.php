<?php

namespace App\Domain\Content\Enums;

/** A story's status (P4, 03-DATA-MODEL §9). Published = available, negotiating or optioned. */
enum StoryStatus: string
{
    case Draft = 'draft';
    case Available = 'available';
    case Negotiating = 'negotiating';
    case Optioned = 'optioned';
    case Withdrawn = 'withdrawn';

    /** @return list<string> */
    public static function published(): array
    {
        return [self::Available->value, self::Negotiating->value, self::Optioned->value];
    }

    public function isPublished(): bool
    {
        return in_array($this->value, self::published(), true);
    }
}
