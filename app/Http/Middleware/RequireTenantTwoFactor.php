<?php

namespace App\Http\Middleware;

use App\Domain\Tenancy\Support\TenantContext;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * When the business requires two-factor authentication (settings.security.require_two_factor),
 * members without it confirmed are sent to their security settings to set it up first.
 */
final class RequireTenantTwoFactor
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $this->context->tenant();
        $user = $request->user();

        if (! $user instanceof User || ! ($tenant->settings['security']['require_two_factor'] ?? false) || $user->two_factor_confirmed_at !== null) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, "{$tenant->name} requires two-factor authentication.");
        }

        Inertia::flash('toast', ['type' => 'warning', 'message' => "{$tenant->name} requires two-factor authentication. Set it up to continue."]);

        return redirect()->route('security.edit');
    }
}
