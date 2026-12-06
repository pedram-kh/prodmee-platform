<?php

namespace App\Domain\Content\Enums;

/** A writer persona's status (P4). Paused: the writer's stories leave Discover (Clearance Q5). */
enum WriterStatus: string
{
    case Active = 'active';
    case Paused = 'paused';
}
