<?php

namespace App\Domain\Tenancy\Enums;

enum CompanyStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
}
