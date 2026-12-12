<?php

use App\Domain\Audit\Enums\ActorType;
use App\Domain\Audit\Models\AuditLog;
use App\Domain\Platform\Models\PlatformAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;

uses(RefreshDatabase::class);

function lastAudit(string $event): ?AuditLog
{
    return AuditLog::query()->where('event', $event)->latest('id')->first();
}

it('records a successful sign-in as a platform event', function (): void {
    $user = User::factory()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    $log = lastAudit('auth.login');
    expect($log)->not->toBeNull()
        ->and($log->tenant_id)->toBeNull()
        ->and($log->actor_type)->toBe(ActorType::User)
        ->and($log->actor_id)->toBe($user->id);
});

it('records a failed sign-in for an existing account without the password', function (): void {
    $user = User::factory()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password-123']);

    $log = lastAudit('auth.login_failed');
    expect($log?->tenant_id)->toBeNull()
        ->and($log?->auditable_id)->toBe($user->id)
        ->and($log?->metadata)->toMatchArray(['email' => strtolower($user->email), 'account_exists' => true])
        ->and(json_encode($log?->getAttributes()))->not->toContain('wrong-password-123');
});

it('records a failed sign-in for an email that has no account', function (): void {
    $this->post('/login', ['email' => 'Nobody@Example.com', 'password' => 'whatever-123456']);

    $log = lastAudit('auth.login_failed');
    expect($log)->not->toBeNull()
        ->and($log->tenant_id)->toBeNull()
        ->and($log->auditable_id)->toBeNull()
        ->and($log->actor_type)->toBe(ActorType::System)
        ->and($log->metadata)->toMatchArray(['email' => 'nobody@example.com', 'account_exists' => false]);
});

it('records a refused sign-in of a disabled account', function (): void {
    $user = User::factory()->create(['status' => 'disabled']);

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    expect(lastAudit('auth.login_refused')?->auditable_id)->toBe($user->id);
});

it('records a lockout after too many attempts', function (): void {
    $user = User::factory()->create();

    foreach (range(1, 6) as $ignored) {
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password-123']);
    }

    expect(lastAudit('auth.lockout'))->not->toBeNull();
});

it('records sign-out', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/logout');

    expect(lastAudit('auth.logout')?->actor_id)->toBe($user->id);
});

it('records password changes without the password', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
        ->put('/settings/password', [
            'current_password' => 'password',
            'password' => 'a-new-long-passphrase',
            'password_confirmation' => 'a-new-long-passphrase',
        ])->assertSessionHasNoErrors();

    $log = lastAudit('auth.password_changed');
    expect($log?->actor_id)->toBe($user->id)
        ->and(json_encode($log?->getAttributes()))->not->toContain('a-new-long-passphrase');
});

it('records two-factor authentication being turned on and off', function (): void {
    $user = User::factory()->create();

    event(new TwoFactorAuthenticationConfirmed($user));
    event(new TwoFactorAuthenticationDisabled($user));

    expect(lastAudit('auth.two_factor_enabled')?->auditable_id)->toBe($user->id)
        ->and(lastAudit('auth.two_factor_disabled')?->auditable_id)->toBe($user->id);
});

it('records failed platform admin sign-ins, including unknown emails', function (): void {
    $this->post('/platform/login', ['email' => 'ghost@example.com', 'password' => 'whatever-123456']);

    $log = lastAudit('platform.login_failed');
    expect($log?->tenant_id)->toBeNull()
        ->and($log?->metadata)->toMatchArray(['step' => 'password', 'email' => 'ghost@example.com', 'account_exists' => false]);
});

it('records platform admin creation', function (): void {
    $this->artisan('platform:create-admin', ['email' => 'ops@example.com', '--name' => 'Ops'])
        ->expectsQuestion('Password', 'a-long-platform-passphrase')
        ->expectsQuestion('Confirm password', 'a-long-platform-passphrase')
        ->assertSuccessful();

    $admin = PlatformAdmin::query()->where('email', 'ops@example.com')->firstOrFail();
    $log = lastAudit('platform.admin_created');

    expect($log?->auditable_id)->toBe($admin->id)
        ->and($log?->tenant_id)->toBeNull()
        ->and($log?->new_values)->toBe(['name' => 'Ops', 'email' => 'ops@example.com']);
});

it('records platform admin sign-in through the platform guard', function (): void {
    $admin = PlatformAdmin::query()->create(['name' => 'Ops', 'email' => 'ops@example.com', 'password' => Hash::make('a-long-platform-passphrase'), 'two_factor_secret' => 'secret', 'two_factor_recovery_codes' => []]);

    auth('platform')->login($admin);

    expect(lastAudit('platform.login')?->actor_type)->toBe(ActorType::PlatformAdmin);
});
