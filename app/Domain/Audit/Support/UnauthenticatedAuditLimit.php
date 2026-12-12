<?php

namespace App\Domain\Audit\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Limits the audit entries that requests from people who aren't signed in can cause (failed
 * sign-ins, lockouts, invitation-link lookups). The audit log is append-only and kept
 * indefinitely, so without a limit anyone could fill it. Entries over the limit are written to
 * the application log instead, with a count.
 */
final class UnauthenticatedAuditLimit
{
    /** Audit entries per kind and IP address per minute. */
    public const int PER_MINUTE = 30;

    public static function allows(string $kind, ?string $ip): bool
    {
        $key = 'audit-unauth:'.$kind.':'.($ip ?? 'none');

        if (RateLimiter::tooManyAttempts($key, self::PER_MINUTE)) {
            Log::warning('audit.suppressed', ['kind' => $kind, 'ip' => $ip]);

            return false;
        }

        RateLimiter::hit($key, 60);

        return true;
    }

    /**
     * True the first time a given fact is seen within the window; for recording repeated
     * identical events once.
     */
    public static function firstWithin(string $fingerprint, int $seconds): bool
    {
        return Cache::add('audit-once:'.hash('sha256', $fingerprint), true, $seconds);
    }
}
