<?php

namespace App\Domain\Identity\Support;

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Identity\Exceptions\AccessRuleViolation;
use App\Domain\Identity\Models\Role;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\Portal;
use App\Domain\Tenancy\Models\TenantMembership;
use Illuminate\Validation\ValidationException;

/**
 * The membership access rules every team change goes through (system architecture §5.4, §6.2):
 *
 * - portal access is a non-empty set of portals, and a manufacturer membership has only the
 *   manufacturer portal;
 * - a manufacturer membership can't hold a role with a staff-only permission;
 * - a business always keeps at least one active Business Owner.
 *
 * Call it inside the current business (TenantContext).
 */
final class AccessRules
{
    /**
     * @param  list<Portal>  $portals
     *
     * @throws ValidationException
     */
    public static function assertPortals(array $portals): void
    {
        if ($portals === []) {
            throw AccessRuleViolation::on('portal_access', 'Choose at least one portal.');
        }

        if (in_array(Portal::Manufacturer, $portals, true) && count($portals) > 1) {
            throw AccessRuleViolation::on('portal_access', 'Manufacturer members can only use the manufacturer portal.');
        }
    }

    /**
     * @param  list<Portal>  $portals
     *
     * @throws ValidationException
     */
    public static function assertRoleFitsPortals(Role $role, array $portals): void
    {
        if (! in_array(Portal::Manufacturer, $portals, true)) {
            return;
        }

        $staffOnly = self::staffOnlyPermissionsOf($role);

        if ($staffOnly !== []) {
            throw AccessRuleViolation::on('role', "The {$role->label()} role includes staff-only permissions (".implode(', ', $staffOnly).') and can\'t be given to a manufacturer member.');
        }
    }

    /**
     * @return list<string>
     */
    public static function staffOnlyPermissionsOf(Role $role): array
    {
        return array_values(array_filter(
            $role->permissions()->pluck('name')->all(),
            fn (string $permission) => PermissionCatalogue::isStaffOnly($permission),
        ));
    }

    /**
     * @throws ValidationException
     */
    public static function assertNotLastOwner(TenantMembership $membership, string $field = 'role'): void
    {
        if (! $membership->isActive() || ! self::isOwner($membership)) {
            return;
        }

        if (self::activeOwnerCount() <= 1) {
            throw AccessRuleViolation::on($field, 'A business must keep at least one active Business Owner.');
        }
    }

    public static function isOwner(TenantMembership $membership): bool
    {
        return MemberRoles::of($membership)?->name === SystemRole::BusinessOwner->value;
    }

    public static function activeOwnerCount(): int
    {
        $owner = Roles::find(SystemRole::BusinessOwner->value);

        if ($owner === null) {
            return 0;
        }

        $userIds = $owner->users()->pluck('users.id')->all();

        return TenantMembership::query()
            ->whereIn('user_id', $userIds)
            ->where('status', MembershipStatus::Active)
            ->count();
    }
}
