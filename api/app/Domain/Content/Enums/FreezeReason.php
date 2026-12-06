<?php

namespace App\Domain\Content\Enums;

/** Why an offer is paused (Clearance Q2): each has its own way back. */
enum FreezeReason: string
{
    /** Another company's exclusive offer was accepted: stays paused (no automatic lapse, TD). */
    case Optioned = 'optioned';
    /** Prodmee unpublished the story: returned when Prodmee republishes it. */
    case Unpublished = 'unpublished';
    /** The writer withdrew the story: returned when the writer publishes it again. */
    case Withdrawn = 'withdrawn';
}
