<?php

use Illuminate\Routing\Route;
use Tests\TenantIsolation\TenantRoutes;

/*
| CI fails if an application route takes a {tenant} parameter but has no isolation coverage,
| or isn't protected by the auth and tenant middleware.
*/

beforeAll(fn () => TenantRoutes::load());

it('covers every tenant route of the application with the isolation harness', function (): void {
    $registered = collect(TenantRoutes::all())->keys()
        ->map(fn (string $uri) => preg_replace('/\{[^}]+\}/', '{}', $uri))
        ->all();

    $uncovered = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn (Route $route) => str_contains($route->uri(), '{tenant}'))
        ->map(fn (Route $route) => preg_replace('/\{[^}]+\}/', '{}', '/'.$route->uri()))
        ->reject(fn (string $uri) => in_array($uri, $registered, true))
        ->values()
        ->all();

    expect($uncovered)->toBe([]);
});

it('protects every tenant route with auth and tenant middleware', function (): void {
    $unprotected = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn (Route $route) => str_contains($route->uri(), '{tenant}'))
        ->reject(fn (Route $route) => in_array('auth', $route->gatherMiddleware(), true) && in_array('tenant', $route->gatherMiddleware(), true))
        ->map(fn (Route $route) => $route->uri())
        ->values()
        ->all();

    expect($unprotected)->toBe([]);
});
