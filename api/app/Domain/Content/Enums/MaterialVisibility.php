<?php

namespace App\Domain\Content\Enums;

/** Public: any internal person of any company opens it. Gated: only with the writer's grant or a deal (P4). */
enum MaterialVisibility: string
{
    case Public = 'public';
    case Gated = 'gated';
}
