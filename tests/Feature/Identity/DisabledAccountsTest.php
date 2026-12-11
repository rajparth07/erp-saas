<?php

use App\Domain\Platform\Models\PlatformAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Tests\Support\Tenancy;

/*
| Disabled accounts (milestone 2.3 review findings M1 and M5).
*/

uses(RefreshDatabase::class);

it('refuses a disabled user at password sign-in, before any session exists', function (): void {
    $user = User::factory()->create(['status' => 'disabled']);

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => 'This account is disabled.']);

    $this->assertGuest('web');
    expect($user->fresh()->last_login_at)->toBeNull();
});

it('does not reveal that an account is disabled without the right password', function (): void {
    $user = User::factory()->create(['status' => 'disabled']);

    $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])
        ->assertSessionHasErrors(['email' => __('auth.failed')]);
});

it('refuses a disabled user with two-factor authentication before the code step', function (): void {
    $user = User::factory()->create([
        'status' => 'disabled',
        'two_factor_secret' => encrypt(app(TwoFactorAuthenticationProvider::class)->generateSecretKey()),
        'two_factor_confirmed_at' => now(),
    ]);

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors('email')
        ->assertSessionMissing('login.id');
});

it('still signs in active users, whatever case the email is typed in', function (): void {
    $user = User::factory()->create(['email' => 'mixed@example.test']);

    $this->post('/login', ['email' => 'Mixed@Example.test', 'password' => 'password'])->assertRedirect('/businesses');
    $this->assertAuthenticatedAs($user);
});

it('signs out a platform admin disabled during their session', function (): void {
    $admin = PlatformAdmin::query()->create([
        'name' => 'Ops', 'email' => 'ops@platform.test', 'password' => 'a-long-platform-password',
        'two_factor_secret' => 'SECRET', 'two_factor_recovery_codes' => [],
    ]);

    $this->actingAs($admin, 'platform')->get('/platform')->assertOk();

    $admin->forceFill(['status' => 'disabled'])->save();

    $this->get('/platform')->assertRedirect('/platform/login');
    $this->assertGuest('platform');
    $this->get('/platform')->assertRedirect('/platform/login');
});

it('does not touch business sessions when checking platform admins', function (): void {
    [, $owner] = Tenancy::tenantWithOwner('alpha');

    $this->actingAs($owner)->get('/app/alpha')->assertOk();
});
