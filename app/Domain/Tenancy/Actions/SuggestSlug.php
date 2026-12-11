<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Support\Str;

/**
 * An available, valid slug for a new business name: lowercase words joined by hyphens, never a
 * reserved word or a slug used before (including by a deleted business). Adds a short random
 * suffix when needed.
 */
final class SuggestSlug
{
    public function handle(string $name): string
    {
        $base = Str::limit(Str::slug($name), 50, '');
        $base = trim($base, '-');

        if (strlen($base) < 3 || in_array($base, Tenant::RESERVED_SLUGS, true)) {
            $base = trim(($base !== '' ? $base.'-' : '').'business', '-');
        }

        $slug = $base;

        while (! preg_match(Tenant::SLUG_PATTERN, $slug) || Tenant::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.Str::lower(Str::random(4));
        }

        return $slug;
    }
}
