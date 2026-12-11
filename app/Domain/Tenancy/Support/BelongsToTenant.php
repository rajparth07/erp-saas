<?php

namespace App\Domain\Tenancy\Support;

use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For every business-owned ([T]) model: tenant-filtered queries, tenant_id filled on create,
 * and no way to create a row for another tenant or move a row between tenants.
 *
 * @property int $tenant_id
 */
trait BelongsToTenant
{
    use GuardsTenantWrites;

    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
