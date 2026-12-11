<?php

namespace Database\Factories;

use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\Portal;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * tenant_id comes from the current TenantContext, so create memberships inside
 * TenantContext::runAs().
 *
 * @extends Factory<TenantMembership>
 */
class TenantMembershipFactory extends Factory
{
    protected $model = TenantMembership::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'status' => MembershipStatus::Active,
            'portal_access' => [Portal::App],
            'joined_at' => now(),
        ];
    }

    public function status(MembershipStatus $status): static
    {
        return $this->state(['status' => $status]);
    }
}
