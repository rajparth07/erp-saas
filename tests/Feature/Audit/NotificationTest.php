<?php

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Identity\Support\MemberRoles;
use App\Domain\Identity\Support\Roles;
use App\Domain\Notifications\Actions\SetNotificationPreference;
use App\Domain\Notifications\Models\BusinessDatabaseNotification;
use App\Domain\Notifications\Support\NotificationChannel;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Exceptions\MissingTenantContext;
use App\Domain\Tenancy\Exceptions\TenantInaccessible;
use App\Domain\Tenancy\Models\TenantMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\Audit\Notifications\ParcelDelayed;
use Tests\Support\Tenancy;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    [$this->a, $this->owner] = Tenancy::tenantWithOwner('alpha');
    [$this->b] = Tenancy::tenantWithOwner('bravo');

    // The owner of alpha is also an admin of bravo: notifications go only to active members.
    Tenancy::as($this->b, fn () => MemberRoles::set(
        TenantMembership::factory()->for($this->owner)->create(['portal_access' => ['app']]),
        Roles::find('business_admin') ?? throw new LogicException('role missing'),
    ));
});

it('queues business notifications on the notifications queue', function (): void {
    Queue::fake();

    Tenancy::as($this->a, fn () => $this->owner->notify(new ParcelDelayed('P-1')));

    Queue::assertPushedOn('notifications', SendQueuedNotifications::class);
});

it('stores the in-app copy with the business it was sent from, even when delivered later', function (): void {
    Tenancy::as($this->a, fn () => $this->owner->notify(new ParcelDelayed('P-1')));

    $stored = Tenancy::as($this->a, fn () => $this->owner->notifications()->first());

    expect($stored)->toBeInstanceOf(BusinessDatabaseNotification::class)
        ->and($stored->tenant_id)->toBe($this->a->id)
        ->and($stored->type)->toBe('fixture.parcel_delayed')
        ->and($stored->data)->toBe(['title' => 'Parcel P-1 is delayed', 'body' => 'A parcel is running late.', 'path' => null]);
});

it('shows a user only the current business\'s notifications', function (): void {
    Tenancy::as($this->a, fn () => $this->owner->notify(new ParcelDelayed('A-1')));
    Tenancy::as($this->b, fn () => $this->owner->notify(new ParcelDelayed('B-1')));

    expect(Tenancy::as($this->a, fn () => $this->owner->notifications()->pluck('data')->pluck('title')->all()))->toBe(['Parcel A-1 is delayed'])
        ->and(Tenancy::as($this->b, fn () => $this->owner->unreadNotifications()->count()))->toBe(1);
});

it('uses the default channels without a preference', function (): void {
    Notification::fake();

    Tenancy::as($this->a, fn () => $this->owner->notify(new ParcelDelayed('P-1')));

    Notification::assertSentTo($this->owner, ParcelDelayed::class, fn ($n, array $channels) => $channels === ['database', 'mail']);
});

it('follows the user\'s preference for the business', function (): void {
    Notification::fake();

    Tenancy::as($this->a, fn () => app(SetNotificationPreference::class)->handle($this->owner, 'fixture.parcel_delayed', [NotificationChannel::Database]));

    Tenancy::as($this->a, fn () => $this->owner->notify(new ParcelDelayed('P-1')));
    Tenancy::as($this->b, fn () => $this->owner->notify(new ParcelDelayed('P-2')));

    Notification::assertSentTo($this->owner, ParcelDelayed::class, fn (ParcelDelayed $n, array $channels) => $n->reference === 'P-1' && $channels === ['database']);
    Notification::assertSentTo($this->owner, ParcelDelayed::class, fn (ParcelDelayed $n, array $channels) => $n->reference === 'P-2' && $channels === ['database', 'mail']);
});

it('sends nothing when the user turned the notification off', function (): void {
    Notification::fake();

    Tenancy::as($this->a, function (): void {
        app(SetNotificationPreference::class)->handle($this->owner, 'fixture.parcel_delayed', []);
        $this->owner->notify(new ParcelDelayed('P-1'));
    });

    Notification::assertNothingSentTo($this->owner);
});

it('cannot be created outside a business', function (): void {
    new ParcelDelayed('P-1');
})->throws(MissingTenantContext::class);

it('is not delivered for a business that is no longer active', function (): void {
    $notification = Tenancy::as($this->a, fn () => new ParcelDelayed('P-1'));
    $this->a->forceFill(['status' => TenantStatus::Suspended])->save();

    $job = new SendQueuedNotifications($this->owner, $notification, ['database']);
    $middleware = $notification->middleware($this->owner, 'database')[0];

    $middleware->handle($job, fn () => null);
})->throws(TenantInaccessible::class);

it('shares the unread count with portal pages', function (): void {
    Tenancy::as($this->a, fn () => $this->owner->notify(new ParcelDelayed('P-1')));
    Tenancy::as($this->b, fn () => $this->owner->notify(new ParcelDelayed('P-2')));
    Tenancy::as($this->a, fn () => $this->owner->notify(new ParcelDelayed('P-3')));

    $this->actingAs($this->owner)->get('/app/alpha')
        ->assertInertia(fn (Assert $page) => $page->where('portal.notifications.unread', 2));
});

it('marks one or all notifications as read', function (): void {
    Tenancy::as($this->a, function (): void {
        $this->owner->notify(new ParcelDelayed('P-1'));
        $this->owner->notify(new ParcelDelayed('P-2'));
    });
    Tenancy::as($this->b, fn () => $this->owner->notify(new ParcelDelayed('B-1')));
    $first = Tenancy::as($this->a, fn () => $this->owner->notifications()->firstOrFail());

    $this->actingAs($this->owner)->post("/app/alpha/notifications/{$first->id}/read")->assertRedirect();
    expect(Tenancy::as($this->a, fn () => $this->owner->unreadNotifications()->count()))->toBe(1);

    $this->post('/app/alpha/notifications/read-all')->assertRedirect();
    expect(Tenancy::as($this->a, fn () => $this->owner->unreadNotifications()->count()))->toBe(0)
        ->and(Tenancy::as($this->b, fn () => $this->owner->unreadNotifications()->count()))->toBe(1);
});

it('returns 404 for someone else\'s notification', function (): void {
    $colleague = Tenancy::memberWithRole($this->a, SystemRole::BusinessAdmin);
    Tenancy::as($this->a, fn () => $colleague->notify(new ParcelDelayed('P-1')));
    $theirs = Tenancy::as($this->a, fn () => $colleague->notifications()->firstOrFail());

    $this->actingAs($this->owner)->post("/app/alpha/notifications/{$theirs->id}/read")->assertNotFound();
});
