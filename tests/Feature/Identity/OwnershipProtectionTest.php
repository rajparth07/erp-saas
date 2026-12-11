<?php

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Identity\Models\Invitation;
use App\Domain\Identity\Support\MemberRoles;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Tenancy;

/*
| Business Admin is "everything except subscription/billing and ownership transfer" (system
| architecture §6.2). Regression tests for the milestone 2.3 review finding C1: an admin could
| promote themselves, invite an owner, and suspend or lock out the real owner.
*/

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Notification::fake();
    [$this->a, $this->owner] = Tenancy::tenantWithOwner('alpha');
    $this->admin = Tenancy::memberWithRole($this->a, SystemRole::BusinessAdmin);
    $this->confirmed = ['auth.password_confirmed_at' => time()];
});

function membershipIdOf(User $user): int
{
    return Tenancy::as(test()->a, fn () => TenantMembership::query()->where('user_id', $user->id)->value('id'));
}

function roleNameOf(User $user): ?string
{
    return Tenancy::as(test()->a, fn () => MemberRoles::of(TenantMembership::query()->where('user_id', $user->id)->sole())?->name);
}

it('does not let an admin promote themselves to Business Owner', function (): void {
    $this->actingAs($this->admin)->withSession($this->confirmed)
        ->put('/app/alpha/team/members/'.membershipIdOf($this->admin), ['role' => 'business_owner', 'portal_access' => ['app']])
        ->assertSessionHasErrors('role');

    expect(roleNameOf($this->admin))->toBe('business_admin');
});

it('does not let anyone change their own role or portals', function (SystemRole $role, string $newRole): void {
    $user = $role === SystemRole::BusinessOwner ? $this->owner : Tenancy::memberWithRole($this->a, $role);

    $this->actingAs($user)->withSession($this->confirmed)
        ->put('/app/alpha/team/members/'.membershipIdOf($user), ['role' => $newRole, 'portal_access' => ['app', 'warehouse']])
        ->assertSessionHasErrors('role');

    expect(roleNameOf($user))->toBe($role->value);
})->with([
    'owner' => [SystemRole::BusinessOwner, 'business_admin'],
    'admin' => [SystemRole::BusinessAdmin, 'finance_manager'],
]);

it('does not let an admin give the Business Owner role to someone else', function (): void {
    $member = Tenancy::memberWithRole($this->a, SystemRole::CustomerSupport);

    $this->actingAs($this->admin)->withSession($this->confirmed)
        ->put('/app/alpha/team/members/'.membershipIdOf($member), ['role' => 'business_owner', 'portal_access' => ['app']])
        ->assertSessionHasErrors('role');

    expect(roleNameOf($member))->toBe('customer_support');
});

it('does not let an admin invite a Business Owner', function (): void {
    $this->actingAs($this->admin)->withSession($this->confirmed)
        ->post('/app/alpha/team/invitations', ['email' => 'pal@example.test', 'role' => 'business_owner', 'portal_access' => ['app']])
        ->assertSessionHasErrors('role');

    expect(Tenancy::as($this->a, fn () => Invitation::query()->count()))->toBe(0);
    Notification::assertNothingSent();
});

it('does not let an admin change, suspend or reactivate an owner', function (): void {
    $ownerId = membershipIdOf($this->owner);

    $this->actingAs($this->admin)->withSession($this->confirmed)
        ->put("/app/alpha/team/members/{$ownerId}", ['role' => 'business_owner', 'portal_access' => ['warehouse', 'app']])
        ->assertSessionHasErrors('role');
    $this->actingAs($this->admin)->withSession($this->confirmed)
        ->put("/app/alpha/team/members/{$ownerId}", ['role' => 'business_admin', 'portal_access' => ['app']])
        ->assertSessionHasErrors('role');
    $this->actingAs($this->admin)->withSession($this->confirmed)
        ->post("/app/alpha/team/members/{$ownerId}/suspend")
        ->assertSessionHasErrors('member');

    expect(roleNameOf($this->owner))->toBe('business_owner')
        ->and(Tenancy::as($this->a, fn () => TenantMembership::query()->findOrFail($ownerId)->status))->toBe(MembershipStatus::Active);

    // A second owner suspended by the first can't be reactivated by an admin either.
    $second = Tenancy::memberWithRole($this->a, SystemRole::BusinessOwner);
    $secondId = membershipIdOf($second);
    $this->actingAs($this->owner)->withSession($this->confirmed)->post("/app/alpha/team/members/{$secondId}/suspend")->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->withSession($this->confirmed)->post("/app/alpha/team/members/{$secondId}/reactivate")->assertSessionHasErrors('member');
    expect(Tenancy::as($this->a, fn () => TenantMembership::query()->findOrFail($secondId)->status))->toBe(MembershipStatus::Suspended);
});

it('keeps the Owner/Admin portal for every Business Owner', function (): void {
    $second = Tenancy::memberWithRole($this->a, SystemRole::BusinessOwner);

    $this->actingAs($this->owner)->withSession($this->confirmed)
        ->put('/app/alpha/team/members/'.membershipIdOf($second), ['role' => 'business_owner', 'portal_access' => ['warehouse']])
        ->assertSessionHasErrors('portal_access');
    $this->actingAs($this->owner)->withSession($this->confirmed)
        ->post('/app/alpha/team/invitations', ['email' => 'co@example.test', 'role' => 'business_owner', 'portal_access' => ['warehouse']])
        ->assertSessionHasErrors('portal_access');

    $this->actingAs($second)->get('/app/alpha/team')->assertOk();
});

it('lets an owner manage owners and give the owner role', function (): void {
    $member = Tenancy::memberWithRole($this->a, SystemRole::CustomerSupport);

    $this->actingAs($this->owner)->withSession($this->confirmed)
        ->put('/app/alpha/team/members/'.membershipIdOf($member), ['role' => 'business_owner', 'portal_access' => ['app']])
        ->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->withSession($this->confirmed)
        ->post('/app/alpha/team/members/'.membershipIdOf($member).'/suspend')
        ->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->withSession($this->confirmed)
        ->post('/app/alpha/team/invitations', ['email' => 'co@example.test', 'role' => 'business_owner', 'portal_access' => ['app']])
        ->assertSessionHasNoErrors();

    expect(roleNameOf($member))->toBe('business_owner');
});

it('lets an admin manage non-owner members', function (): void {
    $member = Tenancy::memberWithRole($this->a, SystemRole::CustomerSupport);

    $this->actingAs($this->admin)->withSession($this->confirmed)
        ->put('/app/alpha/team/members/'.membershipIdOf($member), ['role' => 'finance_manager', 'portal_access' => ['app']])
        ->assertSessionHasNoErrors();

    expect(roleNameOf($member))->toBe('finance_manager');
});

it('offers an admin only the changes they may make', function (): void {
    $this->actingAs($this->admin)->get('/app/alpha/team')->assertInertia(fn (Assert $page) => $page
        ->where('roles', fn ($roles) => collect($roles)->pluck('name')->doesntContain('business_owner'))
        ->where('members', fn ($members) => collect($members)->firstWhere('email', $this->owner->email)['manageable'] === false
            && collect($members)->firstWhere('email', $this->admin->email)['manageable'] === false));

    $this->actingAs($this->owner)->get('/app/alpha/team')->assertInertia(fn (Assert $page) => $page
        ->where('roles', fn ($roles) => collect($roles)->pluck('name')->contains('business_owner'))
        ->where('members', fn ($members) => collect($members)->firstWhere('email', $this->admin->email)['manageable'] === true));
});

it('refuses an owner invitation accepted onto a portal set without the Owner/Admin portal', function (): void {
    $invitation = Tenancy::as($this->a, fn () => Invitation::query()->create([
        'email' => 'old@example.test',
        'role_name' => 'business_owner',
        'portal_access' => ['warehouse'],
        'token_hash' => hash('sha256', str_repeat('b', 64)),
        'invited_by' => $this->owner->id,
        'expires_at' => now()->addDay(),
    ]));
    $user = User::factory()->create(['email' => 'old@example.test']);

    $this->actingAs($user)->post('/invitations/'.str_repeat('b', 64).'/accept')->assertSessionHasErrors('portal_access');
    expect($invitation->fresh()->accepted_at)->toBeNull();
});
