<?php

namespace App\Domain\Identity\Policies;

use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\TenantContext;
use App\Models\User;

final class BusinessSettingsPolicy extends TenantPolicy
{
    public function manageSettings(User $user, Tenant $tenant): bool
    {
        return $tenant->id === app(TenantContext::class)->idOrNull() && $this->allows($user, 'settings.manage');
    }
}
