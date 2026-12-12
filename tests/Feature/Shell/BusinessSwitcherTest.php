<?php

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\Portal;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Tenancy;

/*
| The business switcher lists only the signed-in user's own active memberships of businesses
| they may enter, with the portals each membership allows, and nothing else about them.
*/

uses(RefreshDatabase::class);

beforeEach(function (): void {
    [$this->a, $this->owner] = Tenancy::tenantWithOwner('alpha');
    [$this->b] = Tenancy::tenantWithOwner('bravo');
    [$this->c] = Tenancy::tenantWithOwner('charlie');
    [$this->d] = Tenancy::tenantWithOwner('delta', TenantStatus::Suspended);
    [$this->e, $this->otherOwner] = Tenancy::tenantWithOwner('echo');

    $join = fn ($tenant, array $attributes) => Tenancy::as($tenant, fn () => TenantMembership::factory()->for($this->owner)->create($attributes));

    // bravo: active, two portals. charlie: suspended membership. delta: suspended business.
    $join($this->b, ['portal_access' => [Portal::App, Portal::Warehouse]]);
    $join($this->c, ['status' => MembershipStatus::Suspended, 'portal_access' => [Portal::App]]);
    $join($this->d, ['portal_access' => [Portal::App]]);
});

it('lists only the user\'s active memberships of accessible businesses, with their portals', function (): void {
    $response = $this->actingAs($this->owner)->getJson('/businesses/switcher')->assertOk();

    expect($response->json('businesses'))->toBe([
        [
            'name' => 'Alpha', 'slug' => 'alpha', 'status' => 'active', 'url' => '/app/alpha',
            'portals' => [['key' => 'app', 'label' => 'Owner/Admin', 'url' => '/app/alpha']],
        ],
        [
            'name' => 'Bravo', 'slug' => 'bravo', 'status' => 'active', 'url' => '/app/bravo',
            'portals' => [
                ['key' => 'app', 'label' => 'Owner/Admin', 'url' => '/app/bravo'],
                ['key' => 'warehouse', 'label' => 'Warehouse/Dispatch', 'url' => '/warehouse/bravo'],
            ],
        ],
    ]);
});

it('gives a manufacturer only the manufacturer portal', function (): void {
    $maker = Tenancy::memberWithRole($this->a, SystemRole::Manufacturer);

    expect($this->actingAs($maker)->getJson('/businesses/switcher')->json('businesses'))->toBe([[
        'name' => 'Alpha', 'slug' => 'alpha', 'status' => 'active', 'url' => '/portal/alpha',
        'portals' => [['key' => 'manufacturer', 'label' => 'Manufacturer', 'url' => '/portal/alpha']],
    ]]);
});

it('lists nothing for a user without memberships', function (): void {
    $this->actingAs(User::factory()->create())->getJson('/businesses/switcher')->assertOk()->assertExactJson(['businesses' => []]);
});

it('records one audited bypass per opening, not one per page view', function (): void {
    $this->actingAs($this->owner)->get('/app/alpha')->assertOk();
    $this->actingAs($this->owner)->get('/app/alpha/team')->assertOk();
    expect(AuditLog::query()->where('event', 'tenancy.bypass')->count())->toBe(0);

    $this->actingAs($this->owner)->getJson('/businesses/switcher')->assertOk();
    expect(AuditLog::query()->where('event', 'tenancy.bypass')->where('actor_id', $this->owner->id)->count())->toBe(1);
});

it('requires sign-in and is rate-limited', function (): void {
    $this->getJson('/businesses/switcher')->assertUnauthorized();

    foreach (range(1, 60) as $ignored) {
        $this->actingAs($this->owner)->getJson('/businesses/switcher')->assertOk();
    }
    $this->actingAs($this->owner)->getJson('/businesses/switcher')->assertTooManyRequests();
});

it('shows the same list, with portals, on the businesses page', function (): void {
    $this->actingAs($this->owner)->get('/businesses?choose=1')->assertInertia(fn (Assert $page) => $page
        ->component('businesses/index')
        ->has('businesses', 2)
        ->where('businesses.1.portals.1.url', '/warehouse/bravo'));
});
