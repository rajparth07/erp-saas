<?php

namespace App\Domain\Audit\Support;

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Tenancy\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;

/**
 * The only way to read audit entries in application code: always filtered to the current
 * business. Platform-wide reads arrive with the platform admin console.
 */
final class AuditLogs
{
    /**
     * @return Builder<AuditLog>
     */
    public static function forCurrentBusiness(): Builder
    {
        return AuditLog::query()->where('tenant_id', app(TenantContext::class)->id());
    }
}
