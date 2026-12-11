<?php

use Illuminate\Routing\Route;

/*
| Portal separation (system architecture §5.4): each portal's controllers live in their own
| namespace and are routed only under that portal's prefix, behind that portal's middleware.
*/

const PORTALS = [
    'App' => ['prefix' => 'app/{tenant}', 'middleware' => ['auth', 'verified', 'tenant', 'portal:app', 'tenant.2fa']],
    'Portal' => ['prefix' => 'portal/{tenant}', 'middleware' => ['auth', 'verified', 'tenant', 'portal:manufacturer', 'tenant.2fa']],
    'Warehouse' => ['prefix' => 'warehouse/{tenant}', 'middleware' => ['auth', 'verified', 'tenant', 'portal:warehouse', 'tenant.2fa']],
    'Platform' => ['prefix' => 'platform', 'middleware' => ['platform']],
];

/**
 * @return list<Route>
 */
function appRoutes(): array
{
    return array_values(array_filter(
        app('router')->getRoutes()->getRoutes(),
        fn (Route $route) => str_starts_with($route->getControllerClass() ?? '', 'App\\Http\\Controllers\\'),
    ));
}

it('routes each portal\'s controllers only under that portal', function (): void {
    $misplaced = [];

    foreach (appRoutes() as $route) {
        $namespace = explode('\\', (string) $route->getControllerClass())[3] ?? '';

        if (! array_key_exists($namespace, PORTALS)) {
            continue;
        }

        $prefix = PORTALS[$namespace]['prefix'];

        if ($route->uri() !== $prefix && ! str_starts_with($route->uri(), $prefix.'/')) {
            $misplaced[] = "{$route->getControllerClass()} at /{$route->uri()}";
        }
    }

    expect($misplaced)->toBe([]);
});

it('protects every portal route with that portal\'s middleware', function (): void {
    $missing = [];

    foreach (appRoutes() as $route) {
        foreach (PORTALS as $portal) {
            if ($route->uri() === $portal['prefix'] || str_starts_with($route->uri(), $portal['prefix'].'/')) {
                $diff = array_diff($portal['middleware'], $route->gatherMiddleware());

                if ($diff !== []) {
                    $missing[] = "/{$route->uri()} lacks ".implode(', ', $diff);
                }
            }
        }
    }

    expect($missing)->toBe([]);
});

it('requires the platform guard on every platform page except sign-in', function (): void {
    $open = collect(appRoutes())
        ->filter(fn (Route $route) => str_starts_with($route->uri(), 'platform'))
        ->reject(fn (Route $route) => in_array('auth:platform', $route->gatherMiddleware(), true))
        ->reject(fn (Route $route) => in_array('guest:platform', $route->gatherMiddleware(), true))
        ->map(fn (Route $route) => $route->uri())
        ->values()->all();

    expect($open)->toBe([]);
});

arch('portal controllers do not use each other')
    ->expect('App\Http\Controllers\Portal')
    ->not->toUse(['App\Http\Controllers\App', 'App\Http\Controllers\Warehouse', 'App\Http\Controllers\Platform']);

arch('warehouse controllers do not use other portals')
    ->expect('App\Http\Controllers\Warehouse')
    ->not->toUse(['App\Http\Controllers\App', 'App\Http\Controllers\Portal', 'App\Http\Controllers\Platform']);

arch('platform code never touches business identity internals')
    ->expect('App\Http\Controllers\Platform')
    ->not->toUse(['App\Domain\Identity', 'App\Models\User']);
