<?php

use App\Domain\Platform\Models\PlatformAdmin;
use App\Domain\Platform\Support\RecoveryCodes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\Tenancy;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->secret = app(TwoFactorAuthenticationProvider::class)->generateSecretKey();
    $this->codes = RecoveryCodes::generate();
    $this->admin = PlatformAdmin::query()->create([
        'name' => 'Ops',
        'email' => 'ops@platform.test',
        'password' => 'a-long-platform-password',
        'two_factor_secret' => $this->secret,
        'two_factor_recovery_codes' => $this->codes,
    ]);
});

function currentCode(string $secret): string
{
    return (new Google2FA)->getCurrentOtp($secret);
}

it('signs a platform admin in only after password and two-factor code', function (): void {
    $this->post('/platform/login', ['email' => 'ops@platform.test', 'password' => 'a-long-platform-password'])
        ->assertRedirect('/platform/two-factor');

    $this->assertGuest('platform');
    $this->get('/platform')->assertRedirect('/platform/login');

    $this->post('/platform/two-factor', ['code' => currentCode($this->secret)])->assertRedirect('/platform');

    $this->assertAuthenticatedAs($this->admin, 'platform');
    $this->get('/platform')->assertOk();
    expect($this->admin->fresh()->last_login_at)->not->toBeNull();
});

it('rejects a wrong password and a wrong code', function (): void {
    $this->post('/platform/login', ['email' => 'ops@platform.test', 'password' => 'wrong-password-123'])->assertSessionHasErrors('email');

    $this->post('/platform/login', ['email' => 'ops@platform.test', 'password' => 'a-long-platform-password']);
    $this->post('/platform/two-factor', ['code' => '000000'])->assertSessionHasErrors('code');
    $this->assertGuest('platform');
});

it('accepts each recovery code once', function (): void {
    $code = $this->codes[0];

    $this->post('/platform/login', ['email' => 'ops@platform.test', 'password' => 'a-long-platform-password']);
    $this->post('/platform/two-factor', ['recovery_code' => $code])->assertRedirect('/platform');
    expect($this->admin->fresh()->two_factor_recovery_codes)->not->toContain($code);

    $this->post('/platform/logout');
    $this->post('/platform/login', ['email' => 'ops@platform.test', 'password' => 'a-long-platform-password']);
    $this->post('/platform/two-factor', ['recovery_code' => $code])->assertSessionHasErrors('code');
});

it('cannot reach the two-factor step without the password step', function (): void {
    $this->get('/platform/two-factor')->assertRedirect('/platform/login');
    $this->post('/platform/two-factor', ['code' => currentCode($this->secret)])->assertRedirect('/platform/login');
    $this->assertGuest('platform');
});

it('never lets a business session into the platform', function (): void {
    [, $owner] = Tenancy::tenantWithOwner('alpha');

    $this->actingAs($owner)->get('/platform')->assertRedirect('/platform/login');
    $this->assertGuest('platform');
});

it('never lets a platform session into business routes', function (): void {
    Tenancy::tenantWithOwner('alpha');

    $this->actingAs($this->admin, 'platform')->get('/platform')->assertOk();
    $this->get('/app/alpha')->assertRedirect('/login');
    $this->get('/businesses')->assertRedirect('/login');
});

it('uses a separate session cookie and guard for the platform', function (): void {
    $web = $this->get('/login');
    $webCookie = config('session.cookie');
    expect(Auth::getDefaultDriver())->toBe('web');

    $this->get('/platform/login');
    expect(config('session.cookie'))->toBe($webCookie.'_platform')
        ->and(Auth::getDefaultDriver())->toBe('platform');

    $this->get('/login');
    expect(config('session.cookie'))->toBe($webCookie);
    $web->assertOk();
});

it('rejects business users at the platform login', function (): void {
    [, $owner] = Tenancy::tenantWithOwner('alpha');

    $this->post('/platform/login', ['email' => $owner->email, 'password' => 'password'])->assertSessionHasErrors('email');
});

it('creates platform admins only from the console, with 2FA set up', function (): void {
    $this->artisan('platform:create-admin', ['email' => 'second@platform.test', '--name' => 'Second'])
        ->expectsQuestion('Password', 'another-long-password')
        ->expectsQuestion('Confirm password', 'another-long-password')
        ->expectsOutputToContain('shown only once')
        ->assertSuccessful();

    $admin = PlatformAdmin::query()->where('email', 'second@platform.test')->sole();
    expect($admin->two_factor_secret)->not->toBeEmpty()
        ->and($admin->two_factor_recovery_codes)->toHaveCount(8);

    $this->artisan('platform:create-admin', ['email' => 'third@platform.test', '--name' => 'Third'])
        ->expectsQuestion('Password', 'short')
        ->expectsQuestion('Confirm password', 'short')
        ->assertFailed();
});
