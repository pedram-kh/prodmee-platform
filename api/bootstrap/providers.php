<?php

use App\Domain\Identity\IdentityServiceProvider;
use App\Domain\Tenancy\TenancyServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    IdentityServiceProvider::class,
    TenancyServiceProvider::class,
];
