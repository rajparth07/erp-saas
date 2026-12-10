<?php

use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\Tenancy\Models\Widget;
use Tests\Support\Tenancy;
use Tests\TenantIsolation\TenantRoutes;

uses(RefreshDatabase::class);

/*
| The reusable isolation harness. Modules register their tenant routes in TenantRoutes (from
| milestone 2.3 on); this file runs the same checks against every registered route. Until then it
| runs against a fixture route, which proves the harness itself works.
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
});

afterEach(fn () => TenantRoutes::forget('/app/{tenant}/fixture-widgets/{record}'));

it('serves a business its own records on every registered route', function (): void {
    foreach (TenantRoutes::all() as $route) {
        $own = Tenancy::as($this->a, $route['make']);
        $uri = str_replace(['{tenant}', '{record}'], ['alpha', (string) $own->getKey()], $route['uri']);

        foreach ($route['methods'] as $method) {
            $status = $this->actingAs($this->ownerA)->json($method, $uri)->status();

            expect($status)->toBeLessThan(400, "{$method} {$route['uri']} rejected the business's own record ({$status})");
        }
    }
});

it('returns 404 for another business\'s record on every registered route and method', function (): void {
    foreach (TenantRoutes::all() as $route) {
        $foreign = Tenancy::as($this->b, $route['make']);
        $uri = str_replace(['{tenant}', '{record}'], ['alpha', (string) $foreign->getKey()], $route['uri']);

        foreach ($route['methods'] as $method) {
            $this->actingAs($this->ownerA)->json($method, $uri)->assertNotFound();
        }
    }
});

it('returns 404 when a member uses another business\'s slug', function (): void {
    foreach (TenantRoutes::all() as $route) {
        $foreign = Tenancy::as($this->b, $route['make']);
        $uri = str_replace(['{tenant}', '{record}'], ['bravo', (string) $foreign->getKey()], $route['uri']);

        foreach ($route['methods'] as $method) {
            $this->actingAs($this->ownerA)->json($method, $uri)->assertNotFound();
        }
    }
});
