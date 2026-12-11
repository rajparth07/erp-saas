<?php

namespace App\Domain\Identity\Console;

use App\Domain\Identity\Actions\SeedDefaultRoles;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Identity\Support\AccessRules;
use App\Domain\Identity\Support\MemberRoles;
use App\Domain\Identity\Support\Roles;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Domain\Tenancy\Support\TenantContext;
use Illuminate\Console\Command;

/**
 * Adds the default roles to businesses created before milestone 2.3, and makes the earliest
 * active member Business Owner where a business has no owner yet. Additive and safe to re-run:
 * existing roles, permissions and role assignments are never changed.
 */
final class SeedDefaultRolesCommand extends Command
{
    protected $signature = 'identity:seed-default-roles';

    protected $description = 'Add default roles to every business and an owner where one is missing (additive)';

    public function handle(SeedDefaultRoles $seedRoles, TenantContext $context): int
    {
        Tenant::query()->orderBy('id')->each(function (Tenant $tenant) use ($seedRoles, $context): void {
            $seedRoles->handle($tenant);

            $context->runAs($tenant, function () use ($tenant): void {
                if (AccessRules::activeOwnerCount() > 0) {
                    $this->line("{$tenant->slug}: roles present, owner present");

                    return;
                }

                $first = TenantMembership::query()
                    ->where('status', MembershipStatus::Active)
                    ->orderBy('id')
                    ->first();

                if ($first === null || MemberRoles::of($first) !== null) {
                    $this->warn("{$tenant->slug}: no active member without a role to make owner");

                    return;
                }

                MemberRoles::set($first, Roles::find(SystemRole::BusinessOwner->value) ?? throw new \LogicException('Owner role missing.'));
                $this->line("{$tenant->slug}: roles added, member #{$first->user_id} made Business Owner");
            });
        });

        return self::SUCCESS;
    }
}
