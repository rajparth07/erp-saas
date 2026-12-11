<?php

namespace App\Domain\Audit\Listeners;

use App\Domain\Audit\Actions\RecordAudit;
use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Support\Actor;
use App\Domain\Platform\Models\PlatformAdmin;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Str;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

/**
 * Records sign-in and account security events. These are platform events (no business): a
 * sign-in isn't tied to one business. Failed sign-ins are recorded too, including attempts for
 * emails that have no account (owner decision, milestone 2.4).
 */
final class RecordAuthenticationEvents
{
    public function __construct(private readonly RecordAudit $audit) {}

    public function login(Login $event): void
    {
        [$audited, $actor] = $this->identify($event->user);

        $this->audit->handle(
            $event->guard === 'platform' ? AuditEvent::PlatformLogin : AuditEvent::Login,
            $audited,
            metadata: ['guard' => $event->guard, 'remember' => $event->remember],
            actor: $actor,
            platform: true,
        );
    }

    public function failed(Failed $event): void
    {
        $email = is_string($event->credentials['email'] ?? null) ? Str::lower($event->credentials['email']) : null;
        // Fortify reports a wrong password without the user; look the account up by email so the
        // entry says whose account was tried.
        $user = $event->user ?? ($email !== null && $event->guard !== 'platform' ? User::query()->where('email', $email)->first() : null);
        [$audited] = $this->identify($user);

        $this->audit->handle(
            $event->guard === 'platform' ? AuditEvent::PlatformLoginFailed : AuditEvent::LoginFailed,
            $audited,
            metadata: ['guard' => $event->guard, 'email' => $email, 'account_exists' => $audited !== null],
            actor: Actor::system(),
            platform: true,
        );
    }

    public function lockout(Lockout $event): void
    {
        $this->recordLockout($event->request->input('email'));
    }

    /**
     * Also called by the sign-in rate limiter when it refuses a request.
     */
    public function recordLockout(mixed $email): void
    {
        $this->audit->handle(
            AuditEvent::Lockout,
            metadata: ['email' => is_string($email) ? Str::lower($email) : null],
            actor: Actor::system(),
            platform: true,
        );
    }

    public function logout(Logout $event): void
    {
        [$audited, $actor] = $this->identify($event->user);

        if ($audited === null) {
            return;
        }

        $this->audit->handle(
            $event->guard === 'platform' ? AuditEvent::PlatformLogout : AuditEvent::Logout,
            $audited,
            metadata: ['guard' => $event->guard],
            actor: $actor,
            platform: true,
        );
    }

    public function passwordReset(PasswordReset $event): void
    {
        [$audited, $actor] = $this->identify($event->user);

        $this->audit->handle(AuditEvent::PasswordReset, $audited, actor: $actor, platform: true);
    }

    public function twoFactorConfirmed(TwoFactorAuthenticationConfirmed $event): void
    {
        [$audited, $actor] = $this->identify($event->user);

        $this->audit->handle(AuditEvent::TwoFactorEnabled, $audited, actor: $actor, platform: true);
    }

    public function twoFactorDisabled(TwoFactorAuthenticationDisabled $event): void
    {
        [$audited, $actor] = $this->identify($event->user);

        $this->audit->handle(AuditEvent::TwoFactorDisabled, $audited, actor: $actor, platform: true);
    }

    public function twoFactorFailed(TwoFactorAuthenticationFailed $event): void
    {
        [$audited] = $this->identify($event->user);

        $this->audit->handle(AuditEvent::TwoFactorFailed, $audited, actor: Actor::system(), platform: true);
    }

    public function recoveryCodeUsed(RecoveryCodeReplaced $event): void
    {
        [$audited, $actor] = $this->identify($event->user);

        $this->audit->handle(AuditEvent::RecoveryCodeUsed, $audited, actor: $actor, platform: true);
    }

    /**
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'login',
            Failed::class => 'failed',
            Lockout::class => 'lockout',
            Logout::class => 'logout',
            PasswordReset::class => 'passwordReset',
            TwoFactorAuthenticationConfirmed::class => 'twoFactorConfirmed',
            TwoFactorAuthenticationDisabled::class => 'twoFactorDisabled',
            TwoFactorAuthenticationFailed::class => 'twoFactorFailed',
            RecoveryCodeReplaced::class => 'recoveryCodeUsed',
        ];
    }

    /**
     * @return array{0: User|PlatformAdmin|null, 1: Actor}
     */
    private function identify(mixed $user): array
    {
        return match (true) {
            $user instanceof User => [$user, Actor::user($user)],
            $user instanceof PlatformAdmin => [$user, Actor::platformAdmin($user)],
            default => [null, Actor::system()],
        };
    }
}
