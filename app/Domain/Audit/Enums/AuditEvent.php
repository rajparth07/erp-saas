<?php

namespace App\Domain\Audit\Enums;

/**
 * Audit events recorded since milestone 2.4. Modules add their own cases as they land (refunds,
 * stock adjustments, sheet approvals, status overrides, credential changes).
 */
enum AuditEvent: string
{
    // Business-user sign-in (platform events: no business).
    case Login = 'auth.login';
    case LoginFailed = 'auth.login_failed';
    case LoginRefused = 'auth.login_refused';
    case Lockout = 'auth.lockout';
    case Logout = 'auth.logout';
    case PasswordReset = 'auth.password_reset';
    case PasswordChanged = 'auth.password_changed';
    case TwoFactorEnabled = 'auth.two_factor_enabled';
    case TwoFactorDisabled = 'auth.two_factor_disabled';
    case TwoFactorFailed = 'auth.two_factor_failed';
    case RecoveryCodeUsed = 'auth.recovery_code_used';

    // Team and business settings (business events).
    case InvitationSent = 'team.invitation_sent';
    case InvitationRevoked = 'team.invitation_revoked';
    case InvitationAccepted = 'team.invitation_accepted';
    case MemberAccessChanged = 'team.member_access_changed';
    case MemberSuspended = 'team.member_suspended';
    case MemberReactivated = 'team.member_reactivated';
    case SecuritySettingsChanged = 'settings.security_changed';

    // Platform admin (platform events).
    case PlatformLogin = 'platform.login';
    case PlatformLoginFailed = 'platform.login_failed';
    case PlatformLogout = 'platform.logout';
    case PlatformAdminCreated = 'platform.admin_created';

    // Tenancy.
    case TenantFilterBypassed = 'tenancy.bypass';

    public function label(): string
    {
        return match ($this) {
            self::Login => 'Signed in',
            self::LoginFailed => 'Sign-in failed',
            self::LoginRefused => 'Sign-in refused (account disabled)',
            self::Lockout => 'Sign-in locked out',
            self::Logout => 'Signed out',
            self::PasswordReset => 'Password reset',
            self::PasswordChanged => 'Password changed',
            self::TwoFactorEnabled => 'Two-factor authentication turned on',
            self::TwoFactorDisabled => 'Two-factor authentication turned off',
            self::TwoFactorFailed => 'Two-factor code rejected',
            self::RecoveryCodeUsed => 'Recovery code used',
            self::InvitationSent => 'Invitation sent',
            self::InvitationRevoked => 'Invitation revoked',
            self::InvitationAccepted => 'Invitation accepted',
            self::MemberAccessChanged => 'Member role or portals changed',
            self::MemberSuspended => 'Member suspended',
            self::MemberReactivated => 'Member reactivated',
            self::SecuritySettingsChanged => 'Security settings changed',
            self::PlatformLogin => 'Platform admin signed in',
            self::PlatformLoginFailed => 'Platform sign-in failed',
            self::PlatformLogout => 'Platform admin signed out',
            self::PlatformAdminCreated => 'Platform admin created',
            self::TenantFilterBypassed => 'Business filter bypassed',
        };
    }

    public static function labelFor(string $event): string
    {
        return self::tryFrom($event)?->label() ?? $event;
    }
}
