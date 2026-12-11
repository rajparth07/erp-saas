<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Audit\Actions\RecordAudit;
use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Identity\Support\AccessRules;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Reactivates a suspended membership with the role and portals it had. Same rule as any change:
 * not your own, and an owner's only by another owner.
 */
final class ReactivateMember
{
    public function __construct(private readonly RecordAudit $audit) {}

    /**
     * @throws ValidationException
     */
    public function handle(TenantMembership $membership, User $actor): void
    {
        AccessRules::assertActorMayChange($actor, $membership);

        $previous = $membership->status->value;
        $membership->status = MembershipStatus::Active;
        $membership->joined_at ??= now();
        $membership->save();

        $this->audit->handle(AuditEvent::MemberReactivated, $membership, old: ['status' => $previous], new: ['status' => 'active'], metadata: ['user_id' => $membership->user_id]);
    }
}
