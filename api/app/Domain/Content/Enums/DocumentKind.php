<?php

namespace App\Domain\Content\Enums;

/** A story material's kind (P4, 03-DATA-MODEL §9). */
enum DocumentKind: string
{
    case OnePager = 'one_pager';
    case Deck = 'deck';
    case Bible = 'bible';
    case Script = 'script';
    case Treatment = 'treatment';
    case Sample = 'sample';
    case Video = 'video';
    case Other = 'other';
}
