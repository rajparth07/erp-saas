<?php

namespace App\Domain\Audit\Policies;

use App\Domain\Identity\Policies\TenantPolicy;
use App\Models\User;

final class AuditLogPolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'audit.view');
    }
}
