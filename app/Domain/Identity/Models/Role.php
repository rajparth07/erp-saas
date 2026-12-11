<?php

namespace App\Domain\Identity\Models;

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Tenancy\Support\GuardsTenantWrites;
use Spatie\Permission\Models\Role as PackageRole;

/**
 * A business's role [T]. Reads are tenant-filtered by the permission package itself (team key =
 * tenant_id, resolved from TenantContext); a tenant global scope can't be used because the
 * package caches every business's roles together. Writes are tenant-guarded. Query roles through
 * the Identity module only (enforced by an architecture test).
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property string $guard_name
 */
class Role extends PackageRole
{
    use GuardsTenantWrites;

    public function systemRole(): ?SystemRole
    {
        return SystemRole::tryFrom($this->name);
    }

    public function label(): string
    {
        return $this->systemRole()?->label() ?? $this->name;
    }
}
