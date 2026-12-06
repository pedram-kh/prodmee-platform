<?php

use App\Domain\Content\ContentServiceProvider;
use App\Domain\Greenlight\GreenlightServiceProvider;
use App\Domain\Identity\IdentityServiceProvider;
use App\Domain\Platform\PlatformServiceProvider;
use App\Domain\Sicala\SicalaServiceProvider;
use App\Domain\Slate\SlateServiceProvider;
use App\Domain\Tenancy\TenancyServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\HorizonServiceProvider;

return [
    ContentServiceProvider::class,
    GreenlightServiceProvider::class,
    IdentityServiceProvider::class,
    PlatformServiceProvider::class,
    SicalaServiceProvider::class,
    SlateServiceProvider::class,
    TenancyServiceProvider::class,
    AppServiceProvider::class,
    HorizonServiceProvider::class,
];
