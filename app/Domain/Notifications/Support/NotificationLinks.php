<?php

namespace App\Domain\Notifications\Support;

use App\Domain\Tenancy\Enums\Portal;
use App\Domain\Tenancy\Models\Tenant;

/**
 * Notification links are paths inside one business's portals, never full URLs, so a notification
 * can't send anyone to another site or another business. Checked when a notification is built and
 * again when it is shown (stored data is not trusted).
 */
final class NotificationLinks
{
    /**
     * A path of the form /{app|portal|warehouse}/{business}[/…]: no scheme, host, backslashes,
     * "//", dot segments or control characters.
     */
    public static function isPortalPath(string $path): bool
    {
        if (strlen($path) > 2048 || preg_match('/[\x00-\x1F\x7F\\\\]/', $path) === 1 || str_contains($path, '//')) {
            return false;
        }

        $prefixes = implode('|', array_map(fn (Portal $p) => $p->urlPrefix(), Portal::cases()));

        if (preg_match('~^/('.$prefixes.')/[a-z0-9][a-z0-9-]*(?:[/?#].*)?$~', $path) !== 1) {
            return false;
        }

        $route = (string) strtok($path, '?#');

        return preg_match('#/\.{1,2}(/|$)#', $route) !== 1;
    }

    /**
     * The path when it belongs to the given business; otherwise null (the notification is shown
     * without a link).
     */
    public static function forBusiness(mixed $path, Tenant $tenant): ?string
    {
        if (! is_string($path) || ! self::isPortalPath($path)) {
            return null;
        }

        $segments = explode('/', (string) strtok($path, '?#'));

        return ($segments[2] ?? null) === $tenant->slug ? $path : null;
    }
}
