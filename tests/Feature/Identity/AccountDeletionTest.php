<?php

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Tenancy;

/*
| Regression tests for the milestone 2.3 review finding H3: deleting an account that belongs to a
| business failed with a database error.
*/

uses(RefreshDatabase::class);

it('refuses to delete the account of a business member, with a clear message', function (): void {
    [, $owner] = Tenancy::tenantWithOwner('alpha');

    $this->actingAs($owner)->from('/settings/profile')
        ->delete('/settings/profile', ['password' => 'password'])
        ->assertRedirect('/settings/profile')
        ->assertSessionHasErrors(['password' => 'Your account belongs to Alpha. It can\'t be deleted while you are a member of a business.']);

    expect(User::query()->whereKey($owner->id)->exists())->toBeTrue();
    $this->assertAuthenticatedAs($owner);
});

it('counts suspended memberships too', function (): void {
    [$a] = Tenancy::tenantWithOwner('alpha');
    $member = Tenancy::memberWithRole($a, SystemRole::CustomerSupport);
    Tenancy::as($a, fn () => TenantMembership::query()->where('user_id', $member->id)->update(['status' => MembershipStatus::Suspended]));

    $this->actingAs($member)->delete('/settings/profile', ['password' => 'password'])->assertSessionHasErrors('password');
    expect(User::query()->whereKey($member->id)->exists())->toBeTrue();
});

it('still checks the password first', function (): void {
    [, $owner] = Tenancy::tenantWithOwner('alpha');

    $this->actingAs($owner)->delete('/settings/profile', ['password' => 'wrong-password'])
        ->assertSessionHasErrors(['password' => __('validation.current_password')]);
});

it('deletes an account without memberships', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->delete('/settings/profile', ['password' => 'password'])->assertRedirect('/');
    expect(User::query()->whereKey($user->id)->exists())->toBeFalse();
});
