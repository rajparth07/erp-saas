<?php

namespace Tests\Support;

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Identity\Support\MemberRoles;
use App\Domain\Identity\Support\Roles;
use App\Domain\Tenancy\Actions\CreateTenant;
use App\Domain\Tenancy\Enums\Portal;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Domain\Tenancy\Support\TenantContext;
use App\Models\User;
use Closure;

/**
 * Helpers for tenancy tests and for the tenant isolation harness used by every module.
 */
final class Tenancy
{
    /**
     * A business created through the real onboarding action, with its owner.
     *
     * @return array{0: Tenant, 1: User}
     */
    public static function tenantWithOwner(string $slug, TenantStatus $status = TenantStatus::Active): array
    {
        $owner = User::factory()->create();
        $tenant = app(CreateTenant::class)->handle(ucfirst($slug), $slug, $owner, ['status' => $status]);

        return [$tenant, $owner];
    }

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public static function as(Tenant $tenant, Closure $callback): mixed
    {
        return app(TenantContext::class)->runAs($tenant, $callback);
    }

    /**
     * An active member of the business with one of its roles and, by default, that role's portals.
     *
     * @param  list<Portal>|null  $portals
     */
    public static function memberWithRole(Tenant $tenant, SystemRole $role, ?array $portals = null): User
    {
        $user = User::factory()->create();

        self::as($tenant, function () use ($user, $role, $portals): void {
            $membership = TenantMembership::factory()->for($user)->create(['portal_access' => $portals ?? $role->defaultPortals()]);
            MemberRoles::set($membership, Roles::find($role->value) ?? throw new \LogicException("Role {$role->value} missing."));
        });

        return $user;
    }

    public static function context(): TenantContext
    {
        return app(TenantContext::class);
    }
}
