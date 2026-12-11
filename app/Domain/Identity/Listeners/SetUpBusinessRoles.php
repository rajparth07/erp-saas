<?php

namespace App\Domain\Identity\Listeners;

use App\Domain\Identity\Actions\SeedDefaultRoles;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Identity\Support\MemberRoles;
use App\Domain\Identity\Support\Roles;
use App\Domain\Tenancy\Events\TenantCreated;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Domain\Tenancy\Support\TenantContext;

/**
 * Runs inside CreateTenant's transaction: seeds the default roles and makes the owner the
 * Business Owner.
 */
final class SetUpBusinessRoles
{
    public function __construct(private readonly SeedDefaultRoles $seedRoles, private readonly TenantContext $context) {}

    public function handle(TenantCreated $event): void
    {
        $this->seedRoles->handle($event->tenant);

        $this->context->runAs($event->tenant, function () use ($event): void {
            $membership = TenantMembership::query()->where('user_id', $event->owner->id)->sole();
            $owner = Roles::find(SystemRole::BusinessOwner->value) ?? throw new \LogicException('Business Owner role missing.');

            MemberRoles::set($membership, $owner);
        });
    }
}
