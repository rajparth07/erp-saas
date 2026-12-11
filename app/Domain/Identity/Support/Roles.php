<?php

namespace App\Domain\Identity\Support;

use App\Domain\Identity\Models\Role;
use App\Domain\Tenancy\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Role lookups for the current business. The only place outside the permission package that
 * queries the roles table (enforced by an architecture test), always filtered by tenant_id.
 */
final class Roles
{
    public static function find(string $name): ?Role
    {
        return self::query()->where('name', $name)->first();
    }

    /**
     * @return Collection<int, Role>
     */
    public static function all(): Collection
    {
        return self::query()->with('permissions')->orderBy('id')->get();
    }

    /**
     * @return Builder<Role>
     */
    private static function query(): Builder
    {
        return Role::query()
            ->where('tenant_id', app(TenantContext::class)->id())
            ->where('guard_name', PermissionCatalogue::GUARD);
    }
}
