<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Domain\Tenancy\Support\TenantContext;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The businesses a user can open: their own active memberships of accessible businesses, across
 * tenants. Reads only rows of this user, through a logged bypass.
 */
final class ListUserMemberships
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * @return Collection<int, TenantMembership>
     */
    public function handle(User $user): Collection
    {
        /** @var Collection<int, TenantMembership> $memberships */
        $memberships = $this->context->bypass('list the signed-in user\'s own memberships', fn () => TenantMembership::query()
            ->where('user_id', $user->id)
            ->where('status', MembershipStatus::Active)
            ->with('tenant')
            ->get());

        return $memberships
            ->filter(fn (TenantMembership $membership) => $membership->tenant instanceof Tenant && $membership->tenant->status->allowsAccess())
            ->sortBy(fn (TenantMembership $membership) => $membership->tenant?->name)
            ->values();
    }
}
