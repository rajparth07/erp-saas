<?php

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Tenancy\Enums\Portal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Tenancy;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    [$this->a, $this->owner] = Tenancy::tenantWithOwner('alpha');
});

it('lets each member into the portals their membership grants, and no others', function (SystemRole $role, array $allowed): void {
    $user = Tenancy::memberWithRole($this->a, $role);

    foreach (['app' => '/app/alpha', 'manufacturer' => '/portal/alpha', 'warehouse' => '/warehouse/alpha'] as $portal => $url) {
        $response = $this->actingAs($user)->get($url);

        in_array($portal, $allowed, true) ? $response->assertOk() : $response->assertForbidden();
    }
})->with([
    'owner' => [SystemRole::BusinessOwner, ['app']],
    'manufacturer' => [SystemRole::Manufacturer, ['manufacturer']],
    'warehouse staff' => [SystemRole::WarehouseStaff, ['warehouse']],
    'warehouse manager' => [SystemRole::WarehouseManager, ['app', 'warehouse']],
    'finance' => [SystemRole::FinanceManager, ['app']],
]);

it('keeps a manufacturer out of the Owner/Admin portal and its team routes', function (): void {
    $user = Tenancy::memberWithRole($this->a, SystemRole::Manufacturer);

    $this->actingAs($user)->get('/app/alpha')->assertForbidden();
    $this->actingAs($user)->get('/app/alpha/team')->assertForbidden();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
        ->post('/app/alpha/team/invitations', ['email' => 'x@example.test', 'role' => 'business_admin', 'portal_access' => ['app']])
        ->assertForbidden();
});

it('builds navigation from permissions, and hidden pages are refused', function (): void {
    $support = Tenancy::memberWithRole($this->a, SystemRole::CustomerSupport);

    $this->actingAs($support)->get('/app/alpha')->assertInertia(fn (Assert $page) => $page
        ->component('app/dashboard')
        ->where('portal.key', 'app')
        ->where('portal.business.slug', 'alpha')
        ->where('portal.navigation', [['title' => 'Dashboard', 'href' => '/app/alpha', 'icon' => 'dashboard']]));

    $this->actingAs($support)->get('/app/alpha/team')->assertForbidden();
    $this->actingAs($support)->get('/app/alpha/roles')->assertForbidden();

    $this->actingAs($this->owner)->get('/app/alpha')->assertInertia(fn (Assert $page) => $page
        ->where('portal.navigation.1.title', 'Team')
        ->where('portal.navigation.2.title', 'Roles')
        ->where('portal.navigation.3.title', 'Security'));
});

it('shares no business outside the portals', function (): void {
    $this->actingAs($this->owner)->get('/settings/profile')->assertInertia(fn (Assert $page) => $page->where('portal', null));
});

it('refuses a member whose portal access was removed', function (): void {
    $user = Tenancy::memberWithRole($this->a, SystemRole::WarehouseManager, [Portal::Warehouse]);

    $this->actingAs($user)->get('/app/alpha')->assertForbidden();
    $this->actingAs($user)->get('/warehouse/alpha')->assertOk();
});
