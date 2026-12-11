<?php

namespace App\Domain\Identity\Policies;

use App\Domain\Identity\Models\Invitation;
use App\Models\User;

final class InvitationPolicy extends TenantPolicy
{
    public function create(User $user): bool
    {
        return $this->allows($user, 'team.invite');
    }

    public function delete(User $user, Invitation $invitation): bool
    {
        return $this->allows($user, 'team.invite', $invitation);
    }
}
