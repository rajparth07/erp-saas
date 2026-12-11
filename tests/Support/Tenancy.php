<?php

namespace Tests\Support;

use App\Domain\Tenancy\Actions\CreateTenant;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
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

    public static function context(): TenantContext
    {
        return app(TenantContext::class);
    }
}
