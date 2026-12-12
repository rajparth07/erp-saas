<?php

namespace App\Http\Support;

use App\Domain\Tenancy\Enums\Portal;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Models\User;

/**
 * Portal navigation, built on the server from the user's permissions in the current business
 * (system architecture §5.4.1). Hidden items are also refused by their routes' policies. Modules
 * add their items here as they land.
 */
final class Navigation
{
    /**
     * @return list<array{title: string, href: string, icon: string}>
     */
    public static function for(Portal $portal, Tenant $tenant, User $user): array
    {
        $user->unsetRelation('roles')->unsetRelation('permissions');

        $items = match ($portal) {
            Portal::App => [
                ['title' => 'Dashboard', 'route' => 'app.dashboard', 'icon' => 'dashboard', 'permission' => null],
                ['title' => 'Team', 'route' => 'app.team.index', 'icon' => 'team', 'permission' => 'team.view'],
                ['title' => 'Roles', 'route' => 'app.roles.index', 'icon' => 'roles', 'permission' => 'roles.view'],
                ['title' => 'Security', 'route' => 'app.settings.security.edit', 'icon' => 'settings', 'permission' => 'settings.manage'],
                ['title' => 'Activity', 'route' => 'app.activity.index', 'icon' => 'activity', 'permission' => 'audit.view'],
            ],
            Portal::Manufacturer => [
                ['title' => 'Dashboard', 'route' => 'portal.dashboard', 'icon' => 'dashboard', 'permission' => null],
            ],
            Portal::Warehouse => [
                ['title' => 'Dashboard', 'route' => 'warehouse.dashboard', 'icon' => 'dashboard', 'permission' => null],
            ],
        };

        $visible = array_filter($items, fn (array $item) => $item['permission'] === null || $user->checkPermissionTo($item['permission']));

        return array_values(array_map(fn (array $item) => [
            'title' => $item['title'],
            'href' => route($item['route'], ['tenant' => $tenant->slug], absolute: false),
            'icon' => $item['icon'],
        ], $visible));
    }

    /**
     * Where a member lands in a business: the first portal they can use.
     */
    public static function entryUrl(Tenant $tenant, TenantMembership $membership): string
    {
        $portal = match (true) {
            $membership->canUsePortal(Portal::App) => Portal::App,
            $membership->canUsePortal(Portal::Warehouse) => Portal::Warehouse,
            default => Portal::Manufacturer,
        };

        return route($portal->homeRoute(), ['tenant' => $tenant->slug], absolute: false);
    }

    /**
     * The portals a member may open in a business, with their home pages (business switcher).
     *
     * @return list<array{key: string, label: string, url: string}>
     */
    public static function portals(Tenant $tenant, TenantMembership $membership): array
    {
        $portals = array_filter(Portal::cases(), fn (Portal $portal) => $membership->canUsePortal($portal));

        return array_values(array_map(fn (Portal $portal) => [
            'key' => $portal->value,
            'label' => $portal->label(),
            'url' => route($portal->homeRoute(), ['tenant' => $tenant->slug], absolute: false),
        ], $portals));
    }

    /**
     * Navigation of the internal platform admin interface: running the SaaS platform itself
     * (businesses, plans, subscriptions, integration health), never a business's daily work.
     * Items arrive with their milestones.
     *
     * @return list<array{title: string, href: string, icon: string}>
     */
    public static function platform(): array
    {
        return [
            ['title' => 'Overview', 'href' => route('platform.dashboard', absolute: false), 'icon' => 'dashboard'],
        ];
    }
}
