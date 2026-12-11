<?php

namespace App\Domain\Identity\Policies;

use App\Domain\Tenancy\Models\TenantMembership;
use App\Models\User;

final class MembershipPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'team.view');
    }

    public function view(User $user, TenantMembership $membership): bool
    {
        return $this->allows($user, 'team.view', $membership);
    }

    public function update(User $user, TenantMembership $membership): bool
    {
        return $this->allows($user, 'team.manage', $membership);
    }

    public function suspend(User $user, TenantMembership $membership): bool
    {
        return $this->allows($user, 'team.manage', $membership);
    }
}
