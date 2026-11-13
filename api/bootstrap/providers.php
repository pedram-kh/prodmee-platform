<?php

use App\Domain\Identity\IdentityServiceProvider;
use App\Domain\Platform\PlatformServiceProvider;
use App\Domain\Tenancy\TenancyServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    PlatformServiceProvider::class,
    IdentityServiceProvider::class,
    TenancyServiceProvider::class,
];
