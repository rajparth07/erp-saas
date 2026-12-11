<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Audit\Actions\RecordAudit;
use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Support\Actor;
use App\Domain\Identity\Exceptions\AccessRuleViolation;
use App\Domain\Identity\Models\Invitation;
use App\Domain\Identity\Support\AccessRules;
use App\Domain\Identity\Support\MemberRoles;
use App\Domain\Identity\Support\Roles;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\Portal;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Domain\Tenancy\Support\TenantContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Accepts an invitation for the signed-in user. The user's email must match the invitation, the
 * invitation must be pending, and the role is checked against the access rules again (the role's
 * permissions may have changed since the invitation was sent).
 */
final class AcceptInvitation
{
    public function __construct(private readonly TenantContext $context, private readonly RecordAudit $audit) {}

    /**
     * @throws ValidationException
     */
    public function handle(Invitation $invitation, User $user): TenantMembership
    {
        $tenant = $invitation->tenant;

        if (! $tenant instanceof Tenant || ! $tenant->status->allowsAccess()) {
            throw AccessRuleViolation::on('invitation', 'This business is not currently active.');
        }

        if (! $invitation->isPending()) {
            throw AccessRuleViolation::on('invitation', 'This invitation is no longer valid.');
        }

        if (Str::lower($user->email) !== Str::lower($invitation->email)) {
            throw AccessRuleViolation::on('invitation', 'This invitation was sent to a different email address.');
        }

        return $this->context->runAs($tenant, fn () => DB::transaction(function () use ($invitation, $user): TenantMembership {
            /** @var Invitation $locked */
            $locked = Invitation::query()->lockForUpdate()->findOrFail($invitation->id);

            if (! $locked->isPending()) {
                throw AccessRuleViolation::on('invitation', 'This invitation is no longer valid.');
            }

            if (TenantMembership::query()->where('user_id', $user->id)->exists()) {
                throw AccessRuleViolation::on('invitation', 'You are already a member of this business.');
            }

            $role = Roles::find($locked->role_name) ?? throw AccessRuleViolation::on('invitation', 'The role in this invitation no longer exists.');
            $portals = array_values($locked->portal_access->all());

            AccessRules::assertPortals($portals);
            AccessRules::assertOwnerKeepsAppPortal($role, $portals);
            AccessRules::assertRoleFitsPortals($role, $portals);

            $membership = TenantMembership::query()->create([
                'user_id' => $user->id,
                'status' => MembershipStatus::Active,
                'portal_access' => $portals,
                'joined_at' => now(),
            ]);

            MemberRoles::set($membership, $role);

            $locked->forceFill(['accepted_at' => now(), 'accepted_by' => $user->id])->save();

            $this->audit->handle(AuditEvent::InvitationAccepted, $membership, new: [
                'role' => $role->name,
                'portal_access' => array_map(fn (Portal $portal) => $portal->value, $portals),
            ], metadata: ['invitation_id' => $locked->id], actor: Actor::user($user));

            return $membership;
        }));
    }
}
