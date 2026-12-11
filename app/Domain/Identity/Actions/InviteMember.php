<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Audit\Actions\RecordAudit;
use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Identity\Exceptions\AccessRuleViolation;
use App\Domain\Identity\Models\Invitation;
use App\Domain\Identity\Notifications\BusinessInvitation;
use App\Domain\Identity\Support\AccessRules;
use App\Domain\Identity\Support\Roles;
use App\Domain\Tenancy\Enums\Portal;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Domain\Tenancy\Support\TenantContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Invites someone to the current business with a role and portal access. A newer invitation to
 * the same email replaces any pending one. The link is signed and expires after 7 days.
 */
final class InviteMember
{
    public function __construct(private readonly TenantContext $context, private readonly RecordAudit $audit) {}

    /**
     * @param  list<Portal>  $portals
     *
     * @throws ValidationException
     */
    public function handle(string $email, string $roleName, array $portals, User $inviter): Invitation
    {
        $email = Str::lower(trim($email));
        $role = Roles::find($roleName) ?? throw AccessRuleViolation::on('role', 'Choose a valid role.');

        AccessRules::assertActorMayGrant($inviter, $role);
        AccessRules::assertPortals($portals);
        AccessRules::assertOwnerKeepsAppPortal($role, $portals);
        AccessRules::assertRoleFitsPortals($role, $portals);

        $existingUser = User::query()->where('email', $email)->first();

        if ($existingUser !== null && TenantMembership::query()->where('user_id', $existingUser->id)->exists()) {
            throw AccessRuleViolation::on('email', 'This person is already a member of this business.');
        }

        $token = Str::random(64);
        $expiresAt = now()->addDays(Invitation::VALID_DAYS);

        $invitation = DB::transaction(function () use ($email, $role, $portals, $inviter, $token, $expiresAt): Invitation {
            Invitation::query()
                ->where('email', $email)
                ->whereNull('accepted_at')
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            return Invitation::query()->create([
                'email' => $email,
                'role_name' => $role->name,
                'portal_access' => $portals,
                'token_hash' => Invitation::hashToken($token),
                'invited_by' => $inviter->id,
                'expires_at' => $expiresAt,
            ]);
        });

        $this->audit->handle(AuditEvent::InvitationSent, $invitation, new: [
            'email' => $email,
            'role' => $role->name,
            'portal_access' => array_map(fn (Portal $portal) => $portal->value, $portals),
            'expires_at' => $expiresAt->toIso8601String(),
        ]);

        $url = URL::temporarySignedRoute('invitations.show', $expiresAt, ['token' => $token]);

        Notification::route('mail', $email)->notify(new BusinessInvitation(
            businessName: $this->context->tenant()->name,
            inviterName: $inviter->name,
            roleLabel: $role->label(),
            url: $url,
            expiresOn: $expiresAt->toFormattedDayDateString(),
        ));

        return $invitation;
    }
}
