<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Identity\Exceptions\AccessRuleViolation;
use App\Domain\Identity\Support\AccessRules;
use App\Domain\Identity\Support\MemberRoles;
use App\Domain\Identity\Support\Roles;
use App\Domain\Tenancy\Enums\Portal;
use App\Domain\Tenancy\Models\TenantMembership;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes a member's role and portal access in the current business, under the access rules.
 */
final class UpdateMemberAccess
{
    /**
     * @param  list<Portal>  $portals
     *
     * @throws ValidationException
     */
    public function handle(TenantMembership $membership, string $roleName, array $portals): void
    {
        $role = Roles::find($roleName) ?? throw AccessRuleViolation::on('role', 'Choose a valid role.');

        AccessRules::assertPortals($portals);
        AccessRules::assertRoleFitsPortals($role, $portals);

        if ($roleName !== SystemRole::BusinessOwner->value) {
            AccessRules::assertNotLastOwner($membership);
        }

        DB::transaction(function () use ($membership, $role, $portals): void {
            $membership->portal_access = collect($portals);
            $membership->save();

            MemberRoles::set($membership, $role);
        });
    }
}
