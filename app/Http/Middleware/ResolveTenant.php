<?php

namespace App\Http\Middleware;

use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Domain\Tenancy\Support\TenantContext;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the business from the `{tenant}` route parameter (its slug), checks that the signed-in
 * user is an active member and that the business is accessible, and binds TenantContext for the
 * rest of the request (system architecture §5.2, layer 1).
 *
 * Unknown business, no membership and an inactive membership all return 404, so the response
 * doesn't reveal whether a business exists. A suspended or cancelled business returns 403, and
 * only to its own members. Runs before SubstituteBindings so every other route model is
 * resolved through the tenant filter.
 */
final class ResolveTenant
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $parameter = $route instanceof Route ? $route->parameter('tenant') : null;
        $slug = $parameter instanceof Tenant ? $parameter->slug : $parameter;

        if (! $route instanceof Route || ! is_string($slug) || $slug === '') {
            abort(404);
        }

        $user = $request->user() ?? throw new AuthenticationException;

        $tenant = Tenant::query()->where('slug', $slug)->first() ?? abort(404);

        $this->context->set($tenant);

        try {
            $membership = TenantMembership::query()->where('user_id', $user->getAuthIdentifier())->first();

            if ($membership === null || ! $membership->isActive()) {
                abort(404);
            }

            if (! $tenant->status->allowsAccess()) {
                abort(403, 'This business is not currently active.');
            }

            $route->setParameter('tenant', $tenant);
            $request->attributes->set('tenant_membership', $membership);

            return $next($request);
        } finally {
            $this->context->clear();
        }
    }
}
