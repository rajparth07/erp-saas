<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Support\PermissionCatalogue;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Adds catalogue permissions missing from the permissions table. Never deletes: removing a
 * permission is a reviewed data migration.
 */
final class SyncPermissionCatalogue
{
    public function __construct(private readonly PermissionRegistrar $registrar) {}

    public function handle(): void
    {
        $existing = Permission::query()->where('guard_name', PermissionCatalogue::GUARD)->pluck('name')->all();
        $missing = array_diff(PermissionCatalogue::names(), $existing);

        foreach ($missing as $name) {
            Permission::query()->create(['name' => $name, 'guard_name' => PermissionCatalogue::GUARD]);
        }

        if ($missing !== []) {
            $this->registrar->forgetCachedPermissions();
        }
    }
}
