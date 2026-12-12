<?php

namespace App\Domain\Notifications\Jobs;

use App\Domain\Tenancy\Exceptions\TenantInaccessible;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\TenantContext;
use Closure;

/**
 * Job middleware for queued business notifications: delivers them as the business they were sent
 * from, and not at all for a business that is no longer active.
 */
final class RestoreNotificationTenant
{
    public function __construct(private readonly int $tenantId) {}

    public function handle(object $job, Closure $next): mixed
    {
        $tenant = Tenant::query()->find($this->tenantId);

        if ($tenant === null || ! $tenant->status->allowsAccess()) {
            throw TenantInaccessible::forJob($job::class, $this->tenantId);
        }

        return app(TenantContext::class)->runAs($tenant, fn () => $next($job));
    }
}
