<?php

namespace App\Domain\Audit;

use App\Domain\Audit\Listeners\RecordAuthenticationEvents;
use App\Domain\Audit\Listeners\RecordTenantFilterBypass;
use App\Domain\Audit\Models\AuditLog;
use App\Domain\Audit\Policies\AuditLogPolicy;
use App\Domain\Tenancy\Events\TenantFilterBypassed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class AuditServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(AuditLog::class, AuditLogPolicy::class);

        Event::subscribe(RecordAuthenticationEvents::class);
        Event::listen(TenantFilterBypassed::class, RecordTenantFilterBypass::class);
    }
}
