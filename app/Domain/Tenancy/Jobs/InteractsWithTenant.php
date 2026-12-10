<?php

namespace App\Domain\Tenancy\Jobs;

use App\Domain\Tenancy\Support\TenantContext;

/**
 * For jobs implementing TenantAware. Call bindToCurrentTenant() in the constructor (the job is
 * created while the request or parent job has a tenant context). If a job merges its own
 * middleware, it must keep RestoreTenantContext.
 */
trait InteractsWithTenant
{
    public ?int $tenantId = null;

    protected function bindToCurrentTenant(): void
    {
        $this->tenantId = app(TenantContext::class)->id();
    }

    public function tenantId(): int
    {
        return $this->tenantId ?? throw new \LogicException(static::class.' was dispatched without a tenant: call bindToCurrentTenant() in its constructor.');
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new RestoreTenantContext];
    }
}
