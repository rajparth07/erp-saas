<?php

namespace Tests\TenantIsolation;

use App\Domain\Identity\Enums\SystemRole;
use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * Registry of tenant-scoped routes for the isolation harness (system architecture §12).
 *
 * Every route whose URI contains `{tenant}` must be registered here: TenantRouteCoverageTest fails
 * the build otherwise. Each entry names the role that uses the route and, for routes that take a
 * record, how to create one as the current tenant. The harness then checks, for every method:
 * business A's member can use the route in A; gets 404 for business B's record; and gets 404 when
 * using business B's slug.
 *
 * @phpstan-type Entry array{uri: string, methods: list<string>, make: (Closure(): Model)|null, as: SystemRole}
 */
final class TenantRoutes
{
    /** @var array<string, Entry> */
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
     * @param  (Closure(): Model)|null  $make  Creates the {record} as the current tenant; null when the route takes none.
     * @param  list<string>  $methods
     */
    public static function register(string $uri, ?Closure $make = null, array $methods = ['GET'], SystemRole $as = SystemRole::BusinessOwner): void
    {
        self::$routes[$uri] = ['uri' => $uri, 'methods' => $methods, 'make' => $make, 'as' => $as];
    }

    /**
     * @return array<string, Entry>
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
