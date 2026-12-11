<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Audit\Actions\RecordAudit;
use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Identity\Exceptions\AccessRuleViolation;
use App\Domain\Identity\Support\AccessRules;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Suspends a membership: the member can no longer open the business (404). Their role stays, so
 * reactivation restores the same access.
 */
final class SuspendMember
{
    public function __construct(private readonly RecordAudit $audit) {}

    /**
     * @throws ValidationException
     */
    public function handle(TenantMembership $membership, User $actor): void
    {
        if ($membership->user_id === $actor->id) {
            throw AccessRuleViolation::on('member', 'You can\'t suspend yourself.');
        }

        AccessRules::assertActorMayChange($actor, $membership);
        AccessRules::assertNotLastOwner($membership, 'member');

        $membership->status = MembershipStatus::Suspended;
        $membership->save();

        $this->audit->handle(AuditEvent::MemberSuspended, $membership, old: ['status' => 'active'], new: ['status' => 'suspended'], metadata: ['user_id' => $membership->user_id]);
    }
}
