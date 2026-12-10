<?php

namespace Tests\TenantIsolation;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * Registry of tenant-scoped routes for the isolation harness (system architecture §12).
 *
 * Every route whose URI contains `{tenant}` must be registered here: TenantRouteCoverageTest fails
 * the build otherwise. Each entry says how to create a record as the current tenant and how to
 * request it. The harness then checks that business A can use its own record and gets 404 for
 * business B's record, for every method listed.
 */
final class TenantRoutes
{
    /** @var array<string, array{uri: string, methods: list<string>, make: Closure(): Model}> */
    private static array $routes = [];

    private static bool $loaded = false;

    /**
     * Load the application route registry (tests/TenantIsolation/registry.php) once.
     */
    public static function load(): void
    {
        if (! self::$loaded) {
            require __DIR__.'/registry.php';
        }
    }

    public static function markLoaded(): void
    {
        self::$loaded = true;
    }

    /**
     * @param  list<string>  $methods
     * @param  Closure(): Model  $make  Creates a record as the current tenant.
     */
    public static function register(string $uri, Closure $make, array $methods = ['GET']): void
    {
        self::$routes[$uri] = ['uri' => $uri, 'methods' => $methods, 'make' => $make];
    }

    /**
     * @return array<string, array{uri: string, methods: list<string>, make: Closure(): Model}>
     */
    public static function all(): array
    {
        return self::$routes;
    }

    public static function forget(string $uri): void
    {
        unset(self::$routes[$uri]);
    }
}
