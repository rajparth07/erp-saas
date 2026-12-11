<?php

namespace App\Domain\Tenancy\Support;

use App\Domain\Tenancy\Exceptions\MissingTenantContext;
use App\Domain\Tenancy\Exceptions\TenantMismatch;
use Illuminate\Database\Eloquent\Model;

/**
 * The write half of BelongsToTenant: tenant_id is filled from the context on create, a row can't
 * be created for another tenant, and tenant_id can never change.
 *
 * Use it alone only for models whose reads are tenant-filtered by other means and are listed with
 * a reason in tests/Arch/TenancyArchitectureTest.php (the RBAC role model). Every other
 * business-owned model uses BelongsToTenant.
 */
trait GuardsTenantWrites
{
    public static function bootGuardsTenantWrites(): void
    {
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
}
