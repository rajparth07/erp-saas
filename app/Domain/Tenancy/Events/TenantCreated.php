<?php

namespace App\Domain\Tenancy\Events;

use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;

/**
 * Dispatched by CreateTenant inside its transaction, after the owner's membership and the
 * sequences exist. Listeners run synchronously and in that transaction: if one fails, no business
 * is created. Other modules use it to set up their per-business defaults (roles in Identity).
 */
final readonly class TenantCreated
{
    public function __construct(public Tenant $tenant, public User $owner) {}
}
