<?php

use App\Domain\Identity\IdentityServiceProvider;
use App\Domain\Platform\PlatformServiceProvider;
use App\Domain\Tenancy\TenancyServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    TenancyServiceProvider::class,
    IdentityServiceProvider::class,
    PlatformServiceProvider::class,
];
