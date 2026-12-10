<?php

use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Domain\Tenancy\Support\TenantContext;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\Tenancy\Models\Widget;
use Tests\Support\Tenancy;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Route::middleware(['web', 'auth', 'tenant'])->group(function (): void {
        Route::get('/app/{tenant}/probe', fn (Tenant $tenant, TenantContext $context) => response()->json([
            'tenant' => $tenant->slug,
            'context' => $context->id(),
        ]));

        Route::get('/app/{tenant}/widgets/{widget}', fn (Tenant $tenant, Widget $widget) => response()->json([
            'widget' => $widget->name,
        ]));
    });

    [$this->a, $this->ownerA] = Tenancy::tenantWithOwner('alpha');
    [$this->b, $this->ownerB] = Tenancy::tenantWithOwner('bravo');
});

it('sends guests to the login page', function (): void {
    $this->get('/app/alpha/probe')->assertRedirect(route('login'));
});

it('binds the tenant for an active member and clears it after the response', function (): void {
    $this->actingAs($this->ownerA)
        ->getJson('/app/alpha/probe')
        ->assertOk()
        ->assertExactJson(['tenant' => 'alpha', 'context' => $this->a->id]);

    expect(app(TenantContext::class)->has())->toBeFalse();
});

it('returns 404 for an unknown business', function (): void {
    $this->actingAs($this->ownerA)->get('/app/nope/probe')->assertNotFound();
});

it('returns 404 to a signed-in user who is not a member, without revealing the business', function (): void {
    $this->actingAs($this->ownerB)->get('/app/alpha/probe')->assertNotFound();
    $this->actingAs(User::factory()->create())->get('/app/alpha/probe')->assertNotFound();
});

it('returns 404 for invited and suspended memberships', function (MembershipStatus $status): void {
    $user = User::factory()->create();
    Tenancy::as($this->a, fn () => TenantMembership::factory()->for($user)->status($status)->create());

    $this->actingAs($user)->get('/app/alpha/probe')->assertNotFound();
})->with([MembershipStatus::Invited, MembershipStatus::Suspended]);

it('returns 403 to members of a suspended or cancelled business', function (TenantStatus $status): void {
    $this->a->update(['status' => $status]);

    $this->actingAs($this->ownerA)->get('/app/alpha/probe')->assertForbidden();
    $this->actingAs($this->ownerB)->get('/app/alpha/probe')->assertNotFound();
})->with([TenantStatus::Suspended, TenantStatus::Cancelled]);

it('lets trialing and past-due businesses in', function (TenantStatus $status): void {
    $this->a->update(['status' => $status]);

    $this->actingAs($this->ownerA)->get('/app/alpha/probe')->assertOk();
})->with([TenantStatus::Trialing, TenantStatus::PastDue]);

it('returns 404 for a deleted business', function (): void {
    $this->a->delete();

    $this->actingAs($this->ownerA)->get('/app/alpha/probe')->assertNotFound();
});

it('resolves other route models through the tenant filter', function (): void {
    $own = Tenancy::as($this->a, fn () => Widget::create(['name' => 'mine']));
    $other = Tenancy::as($this->b, fn () => Widget::create(['name' => 'theirs']));

    $this->actingAs($this->ownerA)->getJson("/app/alpha/widgets/{$own->id}")->assertOk()->assertJson(['widget' => 'mine']);
    $this->actingAs($this->ownerA)->get("/app/alpha/widgets/{$other->id}")->assertNotFound();
});
