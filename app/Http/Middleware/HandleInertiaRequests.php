<?php

namespace App\Http\Middleware;

use App\Domain\Tenancy\Enums\Portal;
use App\Domain\Tenancy\Support\TenantContext;
use App\Http\Support\Navigation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            // The current business and portal navigation. Resolved when the page renders, after the
            // tenant middleware has run; null outside the portals.
            'portal' => fn () => $this->portal($request),
            // Navigation of the internal platform admin interface; null everywhere else.
            'platform' => fn () => $request->is('platform', 'platform/*') && Auth::guard('platform')->check()
                ? ['navigation' => Navigation::platform()]
                : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * @return array{key: string, business: array{name: string, slug: string}, navigation: list<array{title: string, href: string, icon: string}>, notifications: array{unread: int}}|null
     */
    private function portal(Request $request): ?array
    {
        $portal = $request->attributes->get('portal');
        $context = app(TenantContext::class);
        $user = $request->user();

        if (! $portal instanceof Portal || ! $context->has() || ! $user instanceof User) {
            return null;
        }

        $tenant = $context->tenant();

        return [
            'key' => $portal->value,
            'business' => ['name' => $tenant->name, 'slug' => $tenant->slug],
            'navigation' => Navigation::for($portal, $tenant, $user),
            'notifications' => ['unread' => $user->unreadNotifications()->count()],
        ];
    }
}
