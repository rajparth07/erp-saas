<?php

namespace App\Domain\Tenancy\Validation;

use App\Domain\Tenancy\Support\TenantContext;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;

/**
 * Tenant-scoped validation rules (system architecture §5.2, layer 8). Plain `exists` / `unique`
 * would look across all businesses and could confirm another business's IDs.
 */
final class TenantRule
{
    public static function exists(string $table, string $column = 'id'): Exists
    {
        return Rule::exists($table, $column)->where('tenant_id', app(TenantContext::class)->id());
    }

    public static function unique(string $table, string $column = 'NULL'): Unique
    {
        return Rule::unique($table, $column)->where('tenant_id', app(TenantContext::class)->id());
    }
}
