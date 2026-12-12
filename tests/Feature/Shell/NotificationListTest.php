<?php

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Notifications\Models\BusinessDatabaseNotification;
use App\Domain\Notifications\Support\NotificationLinks;
use App\Domain\Notifications\Support\NotificationMessage;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\Audit\Notifications\ParcelDelayed;
use Tests\Support\Tenancy;

/*
| The notification list and bell in the three business portals: only the user's own
| notifications in the current business, and links only into that business.
*/

uses(RefreshDatabase::class);

beforeEach(function (): void {
    [$this->a, $this->owner] = Tenancy::tenantWithOwner('alpha');
    [$this->b, $this->otherOwner] = Tenancy::tenantWithOwner('bravo');
    // The owner of alpha is also a member of bravo.
    Tenancy::as($this->b, fn () => TenantMembership::factory()->for($this->owner)->create(['portal_access' => ['app']]));
});

/**
 * Stores an in-app notification directly, as the worker would (data as the server wrote it).
 *
 * @param  array<string, mixed>  $data
 */
function storeNotification($tenant, User $user, array $data, bool $read = false): BusinessDatabaseNotification
{
    return Tenancy::as($tenant, fn () => BusinessDatabaseNotification::query()->create([
        'id' => (string) Str::uuid(),
        'type' => 'test.notification',
        'notifiable_type' => $user->getMorphClass(),
        'notifiable_id' => $user->id,
        'data' => $data,
        'read_at' => $read ? now() : null,
    ]));
}

it('lists only the user\'s own notifications in the current business', function (): void {
    storeNotification($this->a, $this->owner, ['title' => 'Mine in alpha', 'body' => 'Body', 'path' => null]);
    storeNotification($this->b, $this->owner, ['title' => 'Mine in bravo', 'body' => null, 'path' => null]);
    $colleague = Tenancy::memberWithRole($this->a, SystemRole::BusinessAdmin);
    storeNotification($this->a, $colleague, ['title' => 'Colleague in alpha', 'body' => null, 'path' => null]);

    $this->actingAs($this->owner)->get('/app/alpha/notifications')->assertInertia(fn (Assert $page) => $page
        ->component('app/notifications/index')
        ->has('notifications', 1)
        ->where('notifications.0.title', 'Mine in alpha')
        ->where('notifications.0.body', 'Body')
        ->where('portal.notifications.unread', 1));
});

it('filters unread notifications and pages through them', function (): void {
    foreach (range(1, 25) as $i) {
        storeNotification($this->a, $this->owner, ['title' => "N{$i}", 'body' => null, 'path' => null], read: $i <= 2);
    }

    $this->actingAs($this->owner)->get('/app/alpha/notifications?unread=1')->assertInertia(fn (Assert $page) => $page
        ->has('notifications', 20)
        ->where('filters.unread', true)
        ->where('next', fn ($next) => is_string($next)));

    $this->actingAs($this->owner)->get('/app/alpha/notifications')->assertInertia(fn (Assert $page) => $page
        ->has('notifications', 20)
        ->where('previous', null));
});

it('works the same in the manufacturer and warehouse portals, for their own users', function (SystemRole $role, string $prefix): void {
    $user = Tenancy::memberWithRole($this->a, $role);
    $note = storeNotification($this->a, $user, ['title' => 'Batch update', 'body' => null, 'path' => null]);
    storeNotification($this->a, $this->owner, ['title' => 'Owner only', 'body' => null, 'path' => null]);

    $this->actingAs($user)->get("/{$prefix}/alpha/notifications")->assertInertia(fn (Assert $page) => $page
        ->has('notifications', 1)
        ->where('notifications.0.title', 'Batch update'));

    $this->actingAs($user)->post("/{$prefix}/alpha/notifications/{$note->id}/read")->assertRedirect();
    expect($note->fresh()?->read_at)->not->toBeNull();

    storeNotification($this->a, $user, ['title' => 'Another', 'body' => null, 'path' => null]);
    $this->actingAs($user)->post("/{$prefix}/alpha/notifications/read-all")->assertRedirect();
    expect(Tenancy::as($this->a, fn () => $user->unreadNotifications()->count()))->toBe(0)
        ->and(Tenancy::as($this->a, fn () => $this->owner->unreadNotifications()->count()))->toBe(1);
})->with([
    'manufacturer' => [SystemRole::Manufacturer, 'portal'],
    'warehouse staff' => [SystemRole::WarehouseStaff, 'warehouse'],
]);

it('returns 404 for someone else\'s notification and for one from another business', function (): void {
    $colleague = Tenancy::memberWithRole($this->a, SystemRole::BusinessAdmin);
    $theirs = storeNotification($this->a, $colleague, ['title' => 'Theirs', 'body' => null, 'path' => null]);
    $otherBusiness = storeNotification($this->b, $this->owner, ['title' => 'Bravo', 'body' => null, 'path' => null]);

    $this->actingAs($this->owner)->post("/app/alpha/notifications/{$theirs->id}/read")->assertNotFound();
    $this->actingAs($this->owner)->post("/app/alpha/notifications/{$otherBusiness->id}/read")->assertNotFound();
    expect($theirs->fresh()?->read_at)->toBeNull()->and($otherBusiness->fresh()?->read_at)->toBeNull();
});

it('opens a notification\'s link only when it points into this business', function (array $data, ?string $expected): void {
    $note = storeNotification($this->a, $this->owner, ['title' => 'Linked', 'body' => null, ...$data]);

    $response = $this->actingAs($this->owner)->from('/app/alpha/notifications')
        ->post("/app/alpha/notifications/{$note->id}/read?open=1");

    $response->assertRedirect($expected ?? '/app/alpha/notifications');
    $this->actingAs($this->owner)->get('/app/alpha/notifications')->assertInertia(fn (Assert $page) => $page
        ->where('notifications.0.has_link', $expected !== null));
})->with([
    'own business' => [['path' => '/app/alpha/team'], '/app/alpha/team'],
    'own business, another portal' => [['path' => '/warehouse/alpha'], '/warehouse/alpha'],
    'another business' => [['path' => '/app/bravo/team'], null],
    'external URL' => [['path' => 'https://evil.example/phish'], null],
    'protocol-relative' => [['path' => '//evil.example'], null],
    'backslash trick' => [['path' => '/app/alpha\\..\\..\\evil'], null],
    'dot segments' => [['path' => '/app/alpha/../bravo/team'], null],
    'not a portal path' => [['path' => '/platform'], null],
    'not a string' => [['path' => ['x']], null],
    'no link' => [['path' => null], null],
]);

it('refuses to build a notification that links outside the business portals', function (string $path): void {
    new NotificationMessage('Title', path: $path);
})->with(['https://evil.example', '//evil.example', '/platform', '/app', 'javascript:alert(1)', "/app/alpha\n/x"])
    ->throws(InvalidArgumentException::class);

it('checks titles and bodies', function (): void {
    expect(fn () => new NotificationMessage(''))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new NotificationMessage(str_repeat('x', NotificationMessage::MAX_TITLE + 1)))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new NotificationMessage('T', str_repeat('x', NotificationMessage::MAX_BODY + 1)))->toThrow(InvalidArgumentException::class)
        ->and(NotificationLinks::isPortalPath('/portal/alpha/batches/12?tab=qc'))->toBeTrue();
});

it('stores every business notification in the same shape', function (): void {
    Tenancy::as($this->a, fn () => $this->owner->notify(new ParcelDelayed('P-9', '/app/alpha/activity')));

    expect(Tenancy::as($this->a, fn () => $this->owner->notifications()->firstOrFail()->data))->toBe([
        'title' => 'Parcel P-9 is delayed',
        'body' => 'A parcel is running late.',
        'path' => '/app/alpha/activity',
    ]);
});
