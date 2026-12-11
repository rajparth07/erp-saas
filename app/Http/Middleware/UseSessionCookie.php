<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * `session.cookie:{web|platform}`: selects the session cookie and default guard before the session
 * starts. Platform routes use their own cookie (`<name>_platform`) and the `platform` guard, so a
 * business session is never read on /platform and a platform session never on business routes
 * (system architecture §5.4). First middleware of both the web and platform groups.
 */
final class UseSessionCookie
{
    public function handle(Request $request, Closure $next, string $area = 'web'): Response
    {
        $base = (string) config('session.tenant_cookie', config('session.cookie'));
        $cookie = $area === 'platform' ? $base.'_platform' : $base;
        $guard = $area === 'platform' ? 'platform' : 'web';

        if (config('session.cookie') !== $cookie) {
            config(['session.cookie' => $cookie]);
            app('session')->forgetDrivers();
            app()->forgetInstance('session.store');
        }

        Auth::shouldUse($guard);

        return $next($request);
    }
}
