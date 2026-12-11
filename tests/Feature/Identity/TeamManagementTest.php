<?php

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Identity\Models\Invitation;
use App\Domain\Identity\Support\MemberRoles;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Models\TenantMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Tenancy;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Notification::fake();
    [$this->a, $this->owner] = Tenancy::tenantWithOwner('alpha');
    $this->member = Tenancy::memberWithRole($this->a, SystemRole::CustomerSupport);
    $this->membershipId = Tenancy::as($this->a, fn () => TenantMembership::query()->where('user_id', $this->member->id)->value('id'));
    $this->confirmed = ['auth.password_confirmed_at' => time()];
});

it('lists members and pending invitations for members with team.view', function (): void {
    $this->actingAs($this->owner)->get('/app/alpha/team')->assertInertia(fn (Assert $page) => $page
        ->component('app/team/index')
        ->has('members', 2)
        ->where('can.invite', true)
        ->where('can.manage', true));
});

it('changes a member\'s role and portals', function (): void {
    $this->actingAs($this->owner)->withSession($this->confirmed)
        ->put("/app/alpha/team/members/{$this->membershipId}", ['role' => 'finance_manager', 'portal_access' => ['app']])
        ->assertRedirect()->assertSessionHasNoErrors();

    Tenancy::as($this->a, fn () => expect(MemberRoles::of(TenantMembership::query()->findOrFail($this->membershipId))?->name)->toBe('finance_manager'));
});

it('requires a recent password confirmation for team changes', function (): void {
    $this->actingAs($this->owner)
        ->put("/app/alpha/team/members/{$this->membershipId}", ['role' => 'finance_manager', 'portal_access' => ['app']])
        ->assertRedirect(route('password.confirm'));
});

it('refuses team changes without team.manage', function (): void {
    $other = Tenancy::memberWithRole($this->a, SystemRole::FinanceManager);

    $this->actingAs($other)->withSession($this->confirmed)
        ->put("/app/alpha/team/members/{$this->membershipId}", ['role' => 'business_owner', 'portal_access' => ['app']])
        ->assertForbidden();
});

it('suspends a member, who then gets 404, and reactivates them', function (): void {
    $this->actingAs($this->owner)->withSession($this->confirmed)->post("/app/alpha/team/members/{$this->membershipId}/suspend")->assertRedirect();

    expect(Tenancy::as($this->a, fn () => TenantMembership::query()->findOrFail($this->membershipId)->status))->toBe(MembershipStatus::Suspended);
    $this->actingAs($this->member)->get('/app/alpha')->assertNotFound();

    $this->actingAs($this->owner)->withSession($this->confirmed)->post("/app/alpha/team/members/{$this->membershipId}/reactivate");
    $this->actingAs($this->member)->get('/app/alpha')->assertOk();
});

it('sends an invitation from the team page', function (): void {
    $this->actingAs($this->owner)->withSession($this->confirmed)
        ->post('/app/alpha/team/invitations', ['email' => 'Someone@Example.test', 'role' => 'qc_inspector', 'portal_access' => ['app']])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(Tenancy::as($this->a, fn () => Invitation::query()->sole()->email))->toBe('someone@example.test');
});

it('validates invitation input', function (): void {
    $this->actingAs($this->owner)->withSession($this->confirmed)
        ->post('/app/alpha/team/invitations', ['email' => 'not-an-email', 'role' => 'qc_inspector', 'portal_access' => ['moon']])
        ->assertSessionHasErrors(['email', 'portal_access.0']);
});

it('shows roles read-only', function (): void {
    $this->actingAs($this->owner)->get('/app/alpha/roles')->assertInertia(fn (Assert $page) => $page
        ->component('app/roles/index')->has('roles', 10));
});
