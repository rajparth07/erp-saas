<?php

namespace App\Http\Controllers\App;

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Support\PermissionCatalogue;
use App\Domain\Identity\Support\Roles;
use App\Domain\Tenancy\Models\Tenant;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Read-only list of the business's roles and their permissions. Custom roles are edited from a
 * later settings milestone.
 */
final class RoleController extends Controller
{
    public function index(Tenant $tenant): Response
    {
        Gate::authorize('viewAny', Role::class);

        return Inertia::render('app/roles/index', [
            'roles' => Roles::all()->map(fn (Role $role): array => [
                'name' => $role->name,
                'label' => $role->label(),
                'permissions' => $role->permissions->pluck('name')
                    ->sort()->values()
                    ->map(fn (string $name): array => [
                        'name' => $name,
                        'label' => PermissionCatalogue::label($name),
                        'group' => PermissionCatalogue::group($name),
                        'staff_only' => PermissionCatalogue::isStaffOnly($name),
                    ])->all(),
            ])->values(),
        ]);
    }
}
