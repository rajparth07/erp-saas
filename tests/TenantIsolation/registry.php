<?php

/*
| Tenant route registry for the isolation harness. Add one entry per application route that
| takes a {tenant} parameter. Routes are matched by shape, so placeholder names don't need to
| match the route's own. Example:
|
|   TenantRoutes::register('/app/{tenant}/orders/{record}', fn () => Order::factory()->create(), ['GET', 'PUT']);
*/

use App\Domain\Attachments\Enums\AttachmentCategory;
use App\Domain\Attachments\Models\Attachment;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Identity\Models\Invitation;
use App\Domain\Notifications\Models\BusinessDatabaseNotification;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Models\User;
use Illuminate\Support\Str;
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

// A file attached to a member record (visible to whoever may view the member). No file is
// stored: the route only checks access and signs a link.
$attachment = function (): Attachment {
    $membership = TenantMembership::factory()->create();

    return Attachment::query()->create([
        'ulid' => (string) Str::ulid(),
        'attachable_type' => $membership->getMorphClass(),
        'attachable_id' => $membership->id,
        'category' => AttachmentCategory::Report,
        'disk' => 'attachments',
        'path' => 'tenants/test/report/'.Str::lower((string) Str::ulid()).'.pdf',
        'original_name' => 'report.pdf',
        'mime_type' => 'application/pdf',
        'size_bytes' => 10,
        'checksum_sha256' => str_repeat('0', 64),
    ]);
};

// An in-app notification of the business's first member (its owner, who the harness acts as).
$notification = fn (): BusinessDatabaseNotification => BusinessDatabaseNotification::query()->create([
    'id' => (string) Str::uuid(),
    'type' => 'test.notification',
    'notifiable_type' => (new User)->getMorphClass(),
    'notifiable_id' => TenantMembership::query()->orderBy('id')->value('user_id'),
    'data' => ['message' => 'Test'],
]);

// An in-app notification of the business's newest member: the manufacturer or warehouse user the
// harness has just added to act on the portal routes.
$newestMemberNotification = fn (): BusinessDatabaseNotification => BusinessDatabaseNotification::query()->create([
    'id' => (string) Str::uuid(),
    'type' => 'test.notification',
    'notifiable_type' => (new User)->getMorphClass(),
    'notifiable_id' => TenantMembership::query()->orderByDesc('id')->value('user_id'),
    'data' => ['title' => 'Test', 'body' => null, 'path' => null],
]);

// Owner/Admin portal
TenantRoutes::register('/app/{tenant}');
TenantRoutes::register('/app/{tenant}/team');
TenantRoutes::register('/app/{tenant}/roles');
TenantRoutes::register('/app/{tenant}/activity');
TenantRoutes::register('/app/{tenant}/attachments/{record}', $attachment);
TenantRoutes::register('/app/{tenant}/notifications');
TenantRoutes::register('/app/{tenant}/notifications/read-all', methods: ['POST']);
TenantRoutes::register('/app/{tenant}/notifications/{record}/read', $notification, ['POST']);
TenantRoutes::register('/app/{tenant}/settings/security', methods: ['GET', 'PUT']);
TenantRoutes::register('/app/{tenant}/team/invitations', methods: ['POST']);
TenantRoutes::register('/app/{tenant}/team/invitations/{record}', $invitation, ['DELETE']);
TenantRoutes::register('/app/{tenant}/team/members/{record}', $member, ['PUT']);
TenantRoutes::register('/app/{tenant}/team/members/{record}/suspend', $member, ['POST']);
TenantRoutes::register('/app/{tenant}/team/members/{record}/reactivate', $member, ['POST']);

// Manufacturer portal
TenantRoutes::register('/portal/{tenant}', as: SystemRole::Manufacturer);
TenantRoutes::register('/portal/{tenant}/notifications', as: SystemRole::Manufacturer);
TenantRoutes::register('/portal/{tenant}/notifications/read-all', methods: ['POST'], as: SystemRole::Manufacturer);
TenantRoutes::register('/portal/{tenant}/notifications/{record}/read', $newestMemberNotification, ['POST'], as: SystemRole::Manufacturer);

// Warehouse/Dispatch portal
TenantRoutes::register('/warehouse/{tenant}', as: SystemRole::WarehouseStaff);
TenantRoutes::register('/warehouse/{tenant}/notifications', as: SystemRole::WarehouseStaff);
TenantRoutes::register('/warehouse/{tenant}/notifications/read-all', methods: ['POST'], as: SystemRole::WarehouseStaff);
TenantRoutes::register('/warehouse/{tenant}/notifications/{record}/read', $newestMemberNotification, ['POST'], as: SystemRole::WarehouseStaff);
