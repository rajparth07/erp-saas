<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Models\TenantMembership;

final class ReactivateMember
{
    public function handle(TenantMembership $membership): void
    {
        $membership->status = MembershipStatus::Active;
        $membership->joined_at ??= now();
        $membership->save();
    }
}
