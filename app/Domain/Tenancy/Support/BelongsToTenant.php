<?php

namespace App\Domain\Tenancy\Support;

use App\Domain\Tenancy\Exceptions\MissingTenantContext;
use App\Domain\Tenancy\Exceptions\TenantMismatch;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For every business-owned ([T]) model: tenant-filtered queries, tenant_id filled on create,
 * and no way to create a row for another tenant or move a row between tenants.
 *
 * @property int $tenant_id
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model): void {
            $context = app(TenantContext::class);
            $given = $model->getAttribute('tenant_id');

            if ($given === null) {
                $model->setAttribute('tenant_id', $context->id());

                return;
            }

            if ($context->isBypassed()) {
                return;
            }

            if (! $context->has()) {
                throw MissingTenantContext::make('Creating '.$model::class.' requires a tenant context.');
            }

            if ((int) $given !== $context->id()) {
                throw TenantMismatch::onCreate($model::class, (int) $given, $context->id());
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('tenant_id')) {
                throw TenantMismatch::changed($model::class);
            }
        });
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
