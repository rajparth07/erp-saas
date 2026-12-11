<?php

namespace App\Domain\Tenancy\Jobs;

use App\Domain\Tenancy\Exceptions\TenantInaccessible;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\TenantContext;
use Closure;
use LogicException;

/**
 * Job middleware: runs a TenantAware job as its tenant and restores the previous context
 * afterwards, whether the job succeeds or throws. Jobs for a deleted, suspended or cancelled
 * business are not run.
 */
final class RestoreTenantContext
{
    public function handle(object $job, Closure $next): mixed
    {
        if (! $job instanceof TenantAware) {
            throw new LogicException($job::class.' uses RestoreTenantContext but does not implement TenantAware.');
        }

        $tenant = Tenant::query()->find($job->tenantId());

        if ($tenant === null || ! $tenant->status->allowsAccess()) {
            throw TenantInaccessible::forJob($job::class, $job->tenantId());
        }

        return app(TenantContext::class)->runAs($tenant, fn () => $next($job));
    }
}
