<?php

/*
| Tenant route registry for the isolation harness. Add one entry per application route that
| takes a {tenant} parameter. Routes are matched by shape, so placeholder names don't need to
| match the route's own. Example:
|
|   TenantRoutes::register('/app/{tenant}/orders/{record}', fn () => Order::factory()->create(), ['GET', 'PUT']);
*/

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Identity\Models\Invitation;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Models\User;
use Tests\TenantIsolation\TenantRoutes;

TenantRoutes::markLoaded();

$member = fn () => TenantMembership::factory()->create();
$invitation = fn () => Invitation::query()->create([
    'email' => fake()->unique()->safeEmail(),
    'role_name' => SystemRole::CustomerSupport->value,
    'portal_access' => ['app'],
    'token_hash' => hash('sha256', (string) fake()->unique()->uuid()),
    'invited_by' => User::factory()->create()->id,
    'expires_at' => now()->addDay(),
]);

// Owner/Admin portal
TenantRoutes::register('/app/{tenant}');
TenantRoutes::register('/app/{tenant}/team');
TenantRoutes::register('/app/{tenant}/roles');
TenantRoutes::register('/app/{tenant}/settings/security', methods: ['GET', 'PUT']);
TenantRoutes::register('/app/{tenant}/team/invitations', methods: ['POST']);
TenantRoutes::register('/app/{tenant}/team/invitations/{record}', $invitation, ['DELETE']);
TenantRoutes::register('/app/{tenant}/team/members/{record}', $member, ['PUT']);
TenantRoutes::register('/app/{tenant}/team/members/{record}/suspend', $member, ['POST']);
TenantRoutes::register('/app/{tenant}/team/members/{record}/reactivate', $member, ['POST']);

// Manufacturer portal
TenantRoutes::register('/portal/{tenant}', as: SystemRole::Manufacturer);

// Warehouse/Dispatch portal
TenantRoutes::register('/warehouse/{tenant}', as: SystemRole::WarehouseStaff);
