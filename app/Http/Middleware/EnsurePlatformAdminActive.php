<?php

namespace App\Http\Middleware;

use App\Domain\Platform\Models\PlatformAdmin;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out a platform admin whose account is no longer active, on their next request. Part of
 * the `platform` middleware group, after the session starts.
 */
final class EnsurePlatformAdminActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = Auth::guard('platform')->user();

        if ($admin instanceof PlatformAdmin && ! $admin->isActive()) {
            Auth::guard('platform')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('platform.login')->withErrors(['email' => 'This account is disabled.']);
        }

        return $next($request);
    }
}
