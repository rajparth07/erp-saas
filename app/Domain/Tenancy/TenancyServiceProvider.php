<?php

namespace App\Domain\Tenancy;

use App\Domain\Tenancy\Support\TenantContext;
use App\Domain\Tenancy\Support\TenantSchema;
use Illuminate\Support\ServiceProvider;

final class TenancyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Scoped: a fresh, empty context for every request and every queued job.
        $this->app->scoped(TenantContext::class);
    }

    public function boot(): void
    {
        TenantSchema::register();
    }
}
