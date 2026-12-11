<?php

namespace App\Domain\Tenancy\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Filters every query on a business-owned model by the current tenant. With no tenant bound
 * (and no explicit bypass) the query throws instead of returning unscoped rows.
 *
 * @implements Scope<Model>
 */
final class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(TenantContext::class);

        if ($context->isBypassed()) {
            return;
        }

        $builder->where($model->qualifyColumn('tenant_id'), $context->id());
    }
}
