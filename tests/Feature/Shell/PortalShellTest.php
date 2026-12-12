<?php

use App\Domain\Audit\Actions\RecordAudit;
use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Platform\Models\PlatformAdmin;
use App\Domain\Platform\Support\RecoveryCodes;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\TenantMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Tenancy;

/*
| Milestone 2.5: the four interfaces keep separate layouts, navigation and authorization, and
| their dashboards show only live figures the viewer may see.
*/

uses(RefreshDatabase::class);

beforeEach(function (): void {
    [$this->a, $this->owner] = Tenancy::tenantWithOwner('alpha');
});

it('renders each portal\'s pages in that portal\'s folder, so each gets its own layout', function (SystemRole $role, string $url, string $component, string $key): void {
    $user = $role === SystemRole::BusinessOwner ? $this->owner : Tenancy::memberWithRole($this->a, $role);

    $this->actingAs($user)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component($component)
        ->where('portal.key', $key)
        ->where('platform', null));
})->with([
    'owner/admin' => [SystemRole::BusinessOwner, '/app/alpha', 'app/dashboard', 'app'],
    'owner/admin notifications' => [SystemRole::BusinessOwner, '/app/alpha/notifications', 'app/notifications/index', 'app'],
    'manufacturer' => [SystemRole::Manufacturer, '/portal/alpha', 'portal/dashboard', 'manufacturer'],
    'manufacturer notifications' => [SystemRole::Manufacturer, '/portal/alpha/notifications', 'portal/notifications/index', 'manufacturer'],
    'warehouse' => [SystemRole::WarehouseStaff, '/warehouse/alpha', 'warehouse/dashboard', 'warehouse'],
    'warehouse notifications' => [SystemRole::WarehouseStaff, '/warehouse/alpha/notifications', 'warehouse/notifications/index', 'warehouse'],
]);

it('gives manufacturers and warehouse staff only their own portal\'s navigation', function (SystemRole $role, string $url): void {
    $user = Tenancy::memberWithRole($this->a, $role);

    $this->actingAs($user)->get($url)->assertInertia(fn (Assert $page) => $page
        ->has('portal.navigation', 1)
        ->where('portal.navigation.0.title', 'Dashboard')
        ->where('portal.navigation.0.href', $url));
})->with([
    'manufacturer' => [SystemRole::Manufacturer, '/portal/alpha'],
    'warehouse staff' => [SystemRole::WarehouseStaff, '/warehouse/alpha'],
]);

it('keeps each portal\'s notification routes behind that portal\'s access check', function (SystemRole $role, array $refused): void {
    $user = Tenancy::memberWithRole($this->a, $role);

    foreach ($refused as $url) {
        $this->actingAs($user)->get($url)->assertForbidden();
    }
})->with([
    'manufacturer' => [SystemRole::Manufacturer, ['/app/alpha/notifications', '/warehouse/alpha/notifications']],
    'warehouse staff' => [SystemRole::WarehouseStaff, ['/app/alpha/notifications', '/portal/alpha/notifications']],
    'finance manager' => [SystemRole::FinanceManager, ['/portal/alpha/notifications', '/warehouse/alpha/notifications']],
]);

it('shows the owner live team figures and recent activity', function (): void {
    Tenancy::memberWithRole($this->a, SystemRole::FinanceManager);
    $suspended = Tenancy::memberWithRole($this->a, SystemRole::CustomerSupport);
    Tenancy::as($this->a, function () use ($suspended): void {
        TenantMembership::query()->where('user_id', $suspended->id)->firstOrFail()
            ->forceFill(['status' => MembershipStatus::Suspended])->save();
        app(RecordAudit::class)->handle(AuditEvent::MemberSuspended);
    });

    $this->actingAs($this->owner)->get('/app/alpha')->assertInertia(fn (Assert $page) => $page
        ->component('app/dashboard')
        ->where('team.active', 2)
        ->where('team.suspended', 1)
        ->where('team.pending_invitations', 0)
        ->has('activity', 1)
        ->where('activity.0.label', AuditEvent::MemberSuspended->label()));
});

it('hides team figures and activity from members who can\'t open those pages', function (): void {
    $support = Tenancy::memberWithRole($this->a, SystemRole::CustomerSupport);

    $this->actingAs($support)->get('/app/alpha')->assertInertia(fn (Assert $page) => $page
        ->where('team', null)
        ->where('activity', null));
});

it('gives the manufacturer and warehouse homes no business-wide figures', function (SystemRole $role, string $url): void {
    $user = Tenancy::memberWithRole($this->a, $role);

    $this->actingAs($user)->get($url)->assertInertia(fn (Assert $page) => $page
        ->missing('team')
        ->missing('activity')
        ->missing('businesses'));
})->with([
    'manufacturer' => [SystemRole::Manufacturer, '/portal/alpha'],
    'warehouse staff' => [SystemRole::WarehouseStaff, '/warehouse/alpha'],
]);

it('shows platform admins the platform itself: businesses by status and admins, nothing inside a business', function (): void {
    Tenancy::tenantWithOwner('bravo', TenantStatus::Suspended);
    Tenancy::tenantWithOwner('charlie', TenantStatus::Trialing);
    $admin = PlatformAdmin::query()->create([
        'name' => 'Ops', 'email' => 'ops@platform.test', 'password' => 'a-long-platform-password',
        'two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_recovery_codes' => RecoveryCodes::generate(),
    ]);

    $this->actingAs($admin, 'platform')->get('/platform')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('platform/dashboard')
        ->where('businesses.total', 3)
        ->where('businesses.by_status', fn ($rows) => collect($rows)->pluck('total', 'status')->all() === [
            'trialing' => 1, 'active' => 1, 'past_due' => 0, 'suspended' => 1, 'cancelled' => 0,
        ])
        ->where('platform_admins', 1)
        ->where('portal', null)
        ->where('platform.navigation.0.href', '/platform')
        ->missing('users')
        ->missing('team'));
});

it('never shares platform navigation with business users', function (): void {
    $this->actingAs($this->owner)->get('/platform')->assertRedirect('/platform/login');
    $this->actingAs($this->owner)->get('/businesses?choose=1')->assertInertia(fn (Assert $page) => $page
        ->where('platform', null)
        ->where('portal', null));
});
