<?php

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\Tenancy\Models\Widget;
use Tests\Support\Tenancy;
use Tests\TenantIsolation\TenantRoutes;

uses(RefreshDatabase::class);

/*
| The reusable isolation harness. Every tenant route of the application is registered in
| registry.php; this file runs the same checks against each one. A fixture route also runs
| through it, which proves the harness itself catches a cross-tenant record.
*/

beforeAll(fn () => TenantRoutes::load());

beforeEach(function (): void {
    Route::middleware(['web', 'auth', 'tenant'])->group(function (): void {
        Route::get('/app/{tenant}/fixture-widgets/{widget}', fn (Tenant $tenant, Widget $widget) => response()->json(['id' => $widget->id]));
        Route::put('/app/{tenant}/fixture-widgets/{widget}', fn (Tenant $tenant, Widget $widget) => response()->json(['id' => $widget->id]));
        Route::delete('/app/{tenant}/fixture-widgets/{widget}', fn (Tenant $tenant, Widget $widget) => response()->noContent());
    });

    TenantRoutes::register('/app/{tenant}/fixture-widgets/{record}', fn () => Widget::create(['name' => 'w-'.uniqid()]), ['GET', 'PUT', 'DELETE']);

    [$this->a, $this->ownerA] = Tenancy::tenantWithOwner('alpha');
    [$this->b] = Tenancy::tenantWithOwner('bravo');

    // Team and settings changes need a recent password confirmation; give it to every request.
    $this->withSession(['auth.password_confirmed_at' => time()]);
});

afterEach(fn () => TenantRoutes::forget('/app/{tenant}/fixture-widgets/{record}'));

/**
 * The member of business A who uses this route.
 */
function actorFor(SystemRole $role): User
{
    $test = test();

    return $role === SystemRole::BusinessOwner ? $test->ownerA : Tenancy::memberWithRole($test->a, $role);
}

it('lets a member of the business use every registered route', function (): void {
    foreach (TenantRoutes::all() as $route) {
        $actor = actorFor($route['as']);
        $record = $route['make'] ? Tenancy::as($this->a, $route['make']) : null;
        $uri = str_replace(['{tenant}', '{record}'], ['alpha', (string) $record?->getRouteKey()], $route['uri']);

        foreach ($route['methods'] as $method) {
            $status = $this->actingAs($actor)->json($method, $uri)->status();

            // Validation errors (422) and redirects are fine; only refusals and crashes are not.
            expect($status)->not->toBeIn([403, 404, 405, 500], "{$method} {$route['uri']} as {$route['as']->value} returned {$status}");
        }
    }
});

it('returns 404 for another business\'s record on every registered route and method', function (): void {
    foreach (TenantRoutes::all() as $route) {
        if ($route['make'] === null) {
            continue;
        }

        $actor = actorFor($route['as']);
        $foreign = Tenancy::as($this->b, $route['make']);
        $uri = str_replace(['{tenant}', '{record}'], ['alpha', (string) $foreign->getRouteKey()], $route['uri']);

        foreach ($route['methods'] as $method) {
            $this->actingAs($actor)->json($method, $uri)->assertNotFound();
        }
    }
});

it('returns 404 when a member uses another business\'s slug', function (): void {
    foreach (TenantRoutes::all() as $route) {
        $actor = actorFor($route['as']);
        $foreign = $route['make'] ? Tenancy::as($this->b, $route['make']) : null;
        $uri = str_replace(['{tenant}', '{record}'], ['bravo', (string) $foreign?->getRouteKey()], $route['uri']);

        foreach ($route['methods'] as $method) {
            $this->actingAs($actor)->json($method, $uri)->assertNotFound();
        }
    }
});
