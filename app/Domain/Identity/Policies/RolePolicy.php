<?php

namespace App\Domain\Identity\Policies;

use App\Models\User;

final class RolePolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'roles.view');
    }
}
