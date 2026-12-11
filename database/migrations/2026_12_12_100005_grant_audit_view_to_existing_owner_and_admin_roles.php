<?php

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Identity\Support\PermissionCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Milestone 2.4 data migration (additive): the new `audit.view` permission is part of the default
 * Business Owner and Business Admin roles. New businesses get it from SeedDefaultRoles; this gives
 * it to those roles in businesses that already exist. Nothing is removed or changed otherwise.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('permissions')->insertOrIgnore([
            'name' => 'audit.view',
            'guard_name' => PermissionCatalogue::GUARD,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $permissionId = DB::table('permissions')
            ->where('name', 'audit.view')->where('guard_name', PermissionCatalogue::GUARD)
            ->value('id');

        $roleIds = DB::table('roles')
            ->whereIn('name', [SystemRole::BusinessOwner->value, SystemRole::BusinessAdmin->value])
            ->where('guard_name', PermissionCatalogue::GUARD)
            ->pluck('id');

        DB::table('role_has_permissions')->insertOrIgnore(
            $roleIds->map(fn ($roleId) => ['permission_id' => $permissionId, 'role_id' => $roleId])->all(),
        );

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Additive data change: rolling back the schema doesn't take the permission away again.
    }
};
