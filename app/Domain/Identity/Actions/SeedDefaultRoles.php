<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Support\PermissionCatalogue;
use App\Domain\Identity\Support\Roles;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\TenantContext;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates the default roles of a business with their default permissions. Idempotent and
 * additive: existing roles keep their permissions (a business may have changed them later).
 */
final class SeedDefaultRoles
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly SyncPermissionCatalogue $syncCatalogue,
        private readonly PermissionRegistrar $registrar,
    ) {}

    public function handle(Tenant $tenant): void
    {
        $this->syncCatalogue->handle();

        $this->context->runAs($tenant, function (): void {
            foreach (SystemRole::cases() as $systemRole) {
                if (Roles::find($systemRole->value) !== null) {
                    continue;
                }

                $role = Role::query()->create(['name' => $systemRole->value, 'guard_name' => PermissionCatalogue::GUARD]);
                $role->syncPermissions($systemRole->permissions());
            }
        });

        $this->registrar->forgetCachedPermissions();
    }
}
