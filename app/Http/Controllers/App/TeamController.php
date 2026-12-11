<?php

namespace App\Http\Controllers\App;

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Identity\Models\Invitation;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Support\AccessRules;
use App\Domain\Identity\Support\Roles;
use App\Domain\Tenancy\Enums\Portal;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class TeamController extends Controller
{
    public function index(Request $request, Tenant $tenant): Response
    {
        Gate::authorize('viewAny', TenantMembership::class);

        /** @var User $actor */
        $actor = $request->user();

        $actorIsOwner = AccessRules::actorIsOwner($actor);
        $canManage = $actor->checkPermissionTo('team.manage');

        $members = TenantMembership::query()->with('user.roles')->orderBy('id')->get()
            ->map(function (TenantMembership $membership) use ($actor, $actorIsOwner, $canManage): array {
                /** @var Role|null $role */
                $role = $membership->user?->roles->first();

                return [
                    'id' => $membership->id,
                    'name' => $membership->user?->name,
                    'email' => $membership->user?->email,
                    'status' => $membership->status->value,
                    'role' => $role ? ['name' => $role->name, 'label' => $role->label()] : null,
                    'portal_access' => $membership->portal_access->map(fn (Portal $p) => $p->value)->values()->all(),
                    'joined_at' => $membership->joined_at?->toIso8601String(),
                    'is_self' => $membership->user_id === $actor->id,
                    // Mirrors AccessRules::assertActorMayChange (the server checks again).
                    'manageable' => $canManage && $membership->user_id !== $actor->id
                        && ($actorIsOwner || $role?->name !== SystemRole::BusinessOwner->value),
                ];
            });

        $invitations = Invitation::query()
            ->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())
            ->orderByDesc('id')->get()
            ->map(fn (Invitation $invitation): array => [
                'id' => $invitation->id,
                'email' => $invitation->email,
                'role' => SystemRole::tryFrom($invitation->role_name)?->label() ?? $invitation->role_name,
                'portal_access' => $invitation->portal_access->map(fn (Portal $p) => $p->value)->values()->all(),
                'expires_at' => $invitation->expires_at->toIso8601String(),
            ]);

        return Inertia::render('app/team/index', [
            'members' => $members,
            'invitations' => $invitations,
            'roles' => Roles::all()
                ->reject(fn (Role $role) => ! $actorIsOwner && $role->name === SystemRole::BusinessOwner->value)
                ->map(fn (Role $role): array => [
                    'name' => $role->name,
                    'label' => $role->label(),
                    'manufacturer_allowed' => AccessRules::staffOnlyPermissionsOf($role) === [],
                    'default_portals' => array_map(fn (Portal $p) => $p->value, $role->systemRole()?->defaultPortals() ?? [Portal::App]),
                ])->values(),
            'portals' => array_map(fn (Portal $p) => ['value' => $p->value, 'label' => match ($p) {
                Portal::App => 'Owner/Admin',
                Portal::Manufacturer => 'Manufacturer',
                Portal::Warehouse => 'Warehouse/Dispatch',
            }], Portal::cases()),
            'can' => [
                'invite' => Gate::allows('create', Invitation::class),
                'manage' => $canManage,
            ],
        ]);
    }
}
