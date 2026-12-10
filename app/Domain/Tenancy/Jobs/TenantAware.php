<?php

namespace App\Domain\Tenancy\Jobs;

/**
 * A queued job that works on one business's data. Use the InteractsWithTenant trait: it records
 * the tenant when the job is created and restores it when the job runs.
 */
interface TenantAware
{
    public function tenantId(): int;
}
