<?php

use App\Domain\Idempotency\Middleware\EnsureIdempotency;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsurePlatformAdminActive;
use App\Http\Middleware\EnsurePortalAccess;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireTenantTwoFactor;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\UseSessionCookie;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // The three tenant portals (system architecture §5.4). Each has its own route file,
            // controller namespace and portal check; all resolve the business first.
            $tenantStack = ['web', 'auth', 'verified', 'tenant'];

            // idempotent: Idempotency-Key handling for POST requests, after the business checks.
            Route::middleware([...$tenantStack, 'portal:app', 'tenant.2fa', 'idempotent'])
                ->prefix('app/{tenant}')->name('app.')
                ->group(base_path('routes/app.php'));

            Route::middleware([...$tenantStack, 'portal:manufacturer', 'tenant.2fa', 'idempotent'])
                ->prefix('portal/{tenant}')->name('portal.')
                ->group(base_path('routes/portal.php'));

            Route::middleware([...$tenantStack, 'portal:warehouse', 'tenant.2fa', 'idempotent'])
                ->prefix('warehouse/{tenant}')->name('warehouse.')
                ->group(base_path('routes/warehouse.php'));

            // Platform admin: separate session cookie and guard (system architecture §5.3).
            Route::middleware('platform')
                ->prefix('platform')->name('platform.')
                ->group(base_path('routes/platform.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Every request gets an ID first, so all later log entries, jobs and audit rows carry it.
        $middleware->prepend(AssignRequestId::class);

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(prepend: [UseSessionCookie::class.':web'], append: [
            EnsureAccountActive::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->group('platform', [
            UseSessionCookie::class.':platform',
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            ValidateCsrfToken::class,
            EnsurePlatformAdminActive::class,
            SubstituteBindings::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // Tenant routes use ['auth', 'tenant', 'portal:…']. The business, the portal check and the
        // business's 2FA rule all run before route model binding, so every other bound model is
        // looked up through the tenant filter and only for members allowed in that portal.
        $middleware->alias([
            'tenant' => ResolveTenant::class,
            'portal' => EnsurePortalAccess::class,
            'tenant.2fa' => RequireTenantTwoFactor::class,
            'idempotent' => EnsureIdempotency::class,
        ]);
        $middleware->prependToPriorityList(SubstituteBindings::class, ResolveTenant::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsurePortalAccess::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, RequireTenantTwoFactor::class);

        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('platform', 'platform/*')
            ? route('platform.login')
            : route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => $request->is('platform', 'platform/*')
            ? route('platform.dashboard')
            : '/businesses');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
