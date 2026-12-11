<?php

namespace Tests\Fixtures\Audit\Policies;

use App\Domain\Identity\Policies\TenantPolicy;
use App\Models\User;
use Tests\Fixtures\Audit\Models\Parcel;

final class ParcelPolicy extends TenantPolicy
{
    public function view(User $user, Parcel $parcel): bool
    {
        return $this->allows($user, 'orders.view', $parcel);
    }
}
