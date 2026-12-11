<?php

namespace App\Domain\Identity\Support;

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Identity\Exceptions\AccessRuleViolation;
use App\Domain\Identity\Models\Role;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\Portal;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * The membership access rules every team change goes through (system architecture §5.4, §6.2):
 *
 * - portal access is a non-empty set of portals, and a manufacturer membership has only the
 *   manufacturer portal;
 * - a manufacturer membership can't hold a role with a staff-only permission;
 * - a business always keeps at least one active Business Owner, and owners keep the Owner/Admin
 *   portal;
 * - nobody changes their own membership, and only a Business Owner gives the owner role or
 *   changes an owner's membership (Business Admin is "everything except billing and ownership").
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
     * A manufacturer membership stays a manufacturer membership, and a staff membership stays
     * staff: the manufacturer portal can't be added to or removed from an existing membership.
     * Until manufacturer memberships are linked to a manufacturer (milestone 3.6), the portal is
     * what makes someone a manufacturer member, so this keeps staff-only permissions away from
     * them permanently.
     *
     * @param  list<Portal>  $portals
     *
     * @throws ValidationException
     */
    public static function assertMembershipKindUnchanged(TenantMembership $membership, array $portals): void
    {
        $isManufacturer = $membership->canUsePortal(Portal::Manufacturer);

        if ($isManufacturer !== in_array(Portal::Manufacturer, $portals, true)) {
            throw AccessRuleViolation::on('portal_access', $isManufacturer
                ? 'A manufacturer member can only use the manufacturer portal. Staff need their own invitation.'
                : 'A staff member can\'t be moved to the manufacturer portal. Manufacturers need their own invitation.');
        }
    }

    /**
     * A Business Owner always keeps the Owner/Admin portal, so a business can't lose its owner's
     * access to team and settings.
     *
     * @param  list<Portal>  $portals
     *
     * @throws ValidationException
     */
    public static function assertOwnerKeepsAppPortal(Role $role, array $portals): void
    {
        if ($role->name === SystemRole::BusinessOwner->value && ! in_array(Portal::App, $portals, true)) {
            throw AccessRuleViolation::on('portal_access', 'A Business Owner must keep access to the Owner/Admin portal.');
        }
    }

    /**
     * Only a Business Owner can give the Business Owner role (by invitation or by changing a role).
     *
     * @throws ValidationException
     */
    public static function assertActorMayGrant(User $actor, Role $role): void
    {
        if ($role->name === SystemRole::BusinessOwner->value && ! self::actorIsOwner($actor)) {
            throw AccessRuleViolation::on('role', 'Only a Business Owner can give the Business Owner role.');
        }
    }

    /**
     * Whether the actor may change the target membership (role, portals, suspension): never their
     * own, and an owner's only if the actor is an owner too.
     *
     * @throws ValidationException
     */
    public static function assertActorMayChange(User $actor, TenantMembership $target, string $field = 'member'): void
    {
        if ($target->user_id === $actor->id) {
            throw AccessRuleViolation::on($field, 'You can\'t change your own access. Ask a Business Owner.');
        }

        if (self::isOwner($target) && ! self::actorIsOwner($actor)) {
            throw AccessRuleViolation::on($field, 'Only a Business Owner can change another owner\'s access.');
        }
    }

    /**
     * Whether the actor is an active Business Owner of the current business.
     */
    public static function actorIsOwner(User $actor): bool
    {
        $membership = TenantMembership::query()->where('user_id', $actor->id)->first();

        return $membership !== null && $membership->isActive() && self::isOwner($membership);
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
