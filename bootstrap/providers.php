<?php

use App\Domain\Attachments\AttachmentsServiceProvider;
use App\Domain\Audit\AuditServiceProvider;
use App\Domain\Idempotency\IdempotencyServiceProvider;
use App\Domain\Identity\IdentityServiceProvider;
use App\Domain\Notifications\NotificationsServiceProvider;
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
    AuditServiceProvider::class,
    IdempotencyServiceProvider::class,
    AttachmentsServiceProvider::class,
    NotificationsServiceProvider::class,
];
