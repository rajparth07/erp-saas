<?php

use App\Domain\Identity\Enums\SystemRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Tenancy;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    [$this->a, $this->owner] = Tenancy::tenantWithOwner('alpha');
});

it('sends members without 2FA to set it up when the business requires it', function (): void {
    $member = Tenancy::memberWithRole($this->a, SystemRole::FinanceManager);
    $this->a->update(['settings' => ['security' => ['require_two_factor' => true]]]);

    $this->actingAs($member)->get('/app/alpha')->assertRedirect(route('security.edit'));

    $member->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();
    $this->actingAs($member->fresh())->get('/app/alpha')->assertOk();
});

it('lets an owner require 2FA only after setting it up themselves', function (): void {
    $confirmed = ['auth.password_confirmed_at' => time()];

    $this->actingAs($this->owner)->withSession($confirmed)
        ->put('/app/alpha/settings/security', ['require_two_factor' => true])
        ->assertSessionHasErrors('require_two_factor');

    $this->owner->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();

    $this->actingAs($this->owner->fresh())->withSession($confirmed)
        ->put('/app/alpha/settings/security', ['require_two_factor' => true])
        ->assertSessionHasNoErrors();

    expect($this->a->fresh()->settings['security']['require_two_factor'])->toBeTrue();
});

it('refuses business settings without settings.manage', function (): void {
    $member = Tenancy::memberWithRole($this->a, SystemRole::FinanceManager);

    $this->actingAs($member)->withSession(['auth.password_confirmed_at' => time()])->get('/app/alpha/settings/security')->assertForbidden();
});

it('signs out a disabled account', function (): void {
    $this->owner->forceFill(['status' => 'disabled'])->save();

    $this->actingAs($this->owner->fresh())->get('/businesses')->assertRedirect(route('login'));
    $this->assertGuest('web');
});

it('records the last sign-in', function (): void {
    $user = User::factory()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    expect($user->fresh()->last_login_at)->not->toBeNull();
});

it('requires passwords of at least 12 characters', function (): void {
    $this->post('/register', [
        'name' => 'A', 'email' => 'a@example.test', 'business_name' => 'A Co',
        'password' => 'elevenchars', 'password_confirmation' => 'elevenchars',
    ])->assertSessionHasErrors('password');
});

it('adds default roles to existing businesses without changing existing ones', function (): void {
    $this->artisan('identity:seed-default-roles')->expectsOutputToContain('alpha: roles present, owner present')->assertSuccessful();
});
