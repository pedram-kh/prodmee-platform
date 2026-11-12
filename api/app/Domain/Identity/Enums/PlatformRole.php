<?php

namespace App\Domain\Identity\Enums;

enum PlatformRole: string
{
    case None = 'none';
    case Admin = 'admin';
}
