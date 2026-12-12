<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Audit\Actions\RecordAudit;
use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Identity\Exceptions\AccessRuleViolation;
use App\Domain\Identity\Support\AccessRules;
use App\Domain\Identity\Support\MemberRoles;
use App\Domain\Identity\Support\Roles;
use App\Domain\Tenancy\Enums\Portal;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes a member's role and portal access in the current business, under the access rules
 * (including who may change whom: see AccessRules).
 */
final class UpdateMemberAccess
{
    public function __construct(private readonly RecordAudit $audit) {}

    /**
     * @param  list<Portal>  $portals
     *
     * @throws ValidationException
     */
    public function handle(TenantMembership $membership, string $roleName, array $portals, User $actor): void
    {
        $role = Roles::find($roleName) ?? throw AccessRuleViolation::on('role', 'Choose a valid role.');

        AccessRules::assertActorMayChange($actor, $membership, 'role');
        AccessRules::assertActorMayGrant($actor, $role);
        AccessRules::assertPortals($portals);
        AccessRules::assertOwnerKeepsAppPortal($role, $portals);
        AccessRules::assertMembershipKindUnchanged($membership, $portals);
        AccessRules::assertRoleFitsPortals($role, $portals);

        if ($roleName !== SystemRole::BusinessOwner->value) {
            AccessRules::assertNotLastOwner($membership);
        }

        $old = [
            'role' => MemberRoles::of($membership)?->name,
            'portal_access' => $membership->portal_access->map(fn (Portal $portal) => $portal->value)->values()->all(),
        ];

        DB::transaction(function () use ($membership, $role, $portals, $old): void {
            $membership->portal_access = collect($portals);
            $membership->save();

            MemberRoles::set($membership, $role);

            $this->audit->handle(AuditEvent::MemberAccessChanged, $membership, old: $old, new: [
                'role' => $role->name,
                'portal_access' => array_map(fn (Portal $portal) => $portal->value, $portals),
            ], metadata: ['user_id' => $membership->user_id]);
        });
    }
}
