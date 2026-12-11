<?php

namespace App\Http\Middleware;

use App\Domain\Tenancy\Enums\Portal;
use App\Domain\Tenancy\Models\TenantMembership;
use Closure;
use Illuminate\Http\Request;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * `portal:{app|manufacturer|warehouse}`: the membership resolved by ResolveTenant must grant this
 * portal (system architecture §5.4). Runs after ResolveTenant and before route model binding. A
 * member without the portal gets 403: they are a member, so the business's existence isn't secret.
 */
final class EnsurePortalAccess
{
    public function handle(Request $request, Closure $next, string $portal): Response
    {
        $membership = $request->attributes->get('tenant_membership');

        if (! $membership instanceof TenantMembership) {
            throw new LogicException('The portal middleware must run after the tenant middleware.');
        }

        $required = Portal::from($portal);

        if (! $membership->canUsePortal($required)) {
            abort(403, 'You don\'t have access to this portal.');
        }

        $request->attributes->set('portal', $required);

        return $next($request);
    }
}
