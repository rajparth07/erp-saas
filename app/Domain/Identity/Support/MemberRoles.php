<?php

namespace App\Domain\Identity\Support;

use App\Domain\Identity\Models\Role;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Domain\Tenancy\Support\TenantContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * A member's role in the current business. In 2.3 each membership has one role. The only place
 * that assigns roles (enforced by an architecture test), so the access rules can't be skipped.
 */
final class MemberRoles
{
    public static function of(TenantMembership $membership): ?Role
    {
        $user = self::freshUser($membership);

        /** @var Role|null $role */
        $role = $user->roles()->first();

        return $role;
    }

    /**
     * Set the member's role, replacing any other role in this business. Callers check the access
     * rules first.
     */
    public static function set(TenantMembership $membership, Role $role): void
    {
        if ($role->tenant_id !== app(TenantContext::class)->id() || $membership->tenant_id !== $role->tenant_id) {
            throw new LogicException('The role and the membership must belong to the current business.');
        }

        DB::transaction(function () use ($membership, $role): void {
            self::freshUser($membership)->syncRoles([$role]);
        });
    }

    private static function freshUser(TenantMembership $membership): User
    {
        $user = $membership->user ?? throw new LogicException("Membership {$membership->id} has no user.");
        $user->unsetRelation('roles')->unsetRelation('permissions');

        return $user;
    }
}
