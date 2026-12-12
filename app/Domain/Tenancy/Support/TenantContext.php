<?php

namespace App\Domain\Tenancy\Support;

use App\Domain\Tenancy\Events\TenantFilterBypassed;
use App\Domain\Tenancy\Exceptions\MissingTenantContext;
use App\Domain\Tenancy\Models\Tenant;
use Closure;
use Illuminate\Support\Facades\Log;

/**
 * The business the current request or job acts for (system architecture §5.2).
 *
 * Bound as a scoped instance: Laravel discards it after every request and before every queued
 * job, and runAs()/the tenant middleware restore the previous state in `finally`, so a context
 * can't leak from one request or job into the next.
 */
final class TenantContext
{
    private ?Tenant $tenant = null;

    private int $bypassDepth = 0;

    public function set(Tenant $tenant): void
    {
        if (! $tenant->exists) {
            throw MissingTenantContext::make('A tenant must be saved before it can become the context.');
        }

        $this->tenant = $tenant;
    }

    public function clear(): void
    {
        $this->tenant = null;
        $this->bypassDepth = 0;
    }

    public function has(): bool
    {
        return $this->tenant !== null;
    }

    public function tenant(): Tenant
    {
        return $this->tenant ?? throw MissingTenantContext::make();
    }

    public function id(): int
    {
        return $this->tenant()->id;
    }

    public function idOrNull(): ?int
    {
        return $this->tenant?->id;
    }

    public function isBypassed(): bool
    {
        return $this->bypassDepth > 0;
    }

    /**
     * Run a callback as the given tenant, then restore whatever was current before.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public function runAs(Tenant $tenant, Closure $callback): mixed
    {
        $previousTenant = $this->tenant;
        $previousDepth = $this->bypassDepth;

        $this->set($tenant);
        $this->bypassDepth = 0;

        try {
            return $callback();
        } finally {
            $this->tenant = $previousTenant;
            $this->bypassDepth = $previousDepth;
        }
    }

    /**
     * Run a callback without the tenant filter. Only for platform-admin code and reviewed jobs
     * that must work across businesses. Every use is logged with its reason and recorded in the
     * audit log (TenantFilterBypassed, milestone 2.4).
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public function bypass(string $reason, Closure $callback): mixed
    {
        Log::info('tenancy.bypass', [
            'reason' => $reason,
            'tenant_id' => $this->idOrNull(),
        ]);

        event(new TenantFilterBypassed($reason, $this->idOrNull()));

        $this->bypassDepth++;

        try {
            return $callback();
        } finally {
            $this->bypassDepth--;
        }
    }
}
