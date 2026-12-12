<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Audit\Actions\RecordAudit;
use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Support\Actor;
use App\Domain\Audit\Support\SignInIdentifier;
use App\Domain\Audit\Support\UnauthenticatedAuditLimit;
use App\Domain\Platform\Models\PlatformAdmin;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;

/**
 * Platform admin sign-in: password, then a mandatory two-factor code or recovery code. The admin
 * is signed in to the `platform` guard only after both steps.
 */
final class AuthController extends Controller
{
    private const string PENDING = 'platform.login.pending_id';

    public function create(): Response
    {
        return Inertia::render('platform/login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $key = 'platform-login:'.Str::lower($credentials['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.']);
        }

        $admin = PlatformAdmin::query()->where('email', Str::lower($credentials['email']))->first();

        if ($admin === null || ! $admin->isActive() || ! Hash::check($credentials['password'], $admin->password)) {
            RateLimiter::hit($key, 60);

            if (UnauthenticatedAuditLimit::allows('platform_login_failed', $request->ip())) {
                app(RecordAudit::class)->handle(AuditEvent::PlatformLoginFailed, $admin, metadata: [
                    'step' => 'password',
                    ...SignInIdentifier::describe($credentials['email']),
                    'account_exists' => $admin !== null,
                ], actor: Actor::system(), platform: true);
            }

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        RateLimiter::clear($key);
        $request->session()->put(self::PENDING, $admin->id);

        return redirect()->route('platform.two-factor.create');
    }

    public function twoFactor(Request $request): Response|RedirectResponse
    {
        if (! $request->session()->has(self::PENDING)) {
            return redirect()->route('platform.login');
        }

        return Inertia::render('platform/two-factor');
    }

    public function verifyTwoFactor(Request $request, TwoFactorAuthenticationProvider $provider): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:10'],
            'recovery_code' => ['nullable', 'string', 'max:64'],
        ]);

        $pendingId = $request->session()->get(self::PENDING);
        $admin = is_int($pendingId) ? PlatformAdmin::query()->whereKey($pendingId)->first() : null;

        if ($admin === null || ! $admin->isActive()) {
            $request->session()->forget(self::PENDING);

            return redirect()->route('platform.login');
        }

        $key = 'platform-2fa:'.$admin->id;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['code' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.']);
        }

        $valid = false;

        if (filled($data['code'] ?? null)) {
            $valid = $provider->verify($admin->two_factor_secret, (string) $data['code']);
        } elseif (filled($data['recovery_code'] ?? null)) {
            $codes = $admin->two_factor_recovery_codes;
            $index = array_search((string) $data['recovery_code'], $codes, true);

            if ($index !== false) {
                unset($codes[$index]);
                $admin->two_factor_recovery_codes = array_values($codes);
                $admin->save();
                $valid = true;
            }
        }

        if (! $valid) {
            RateLimiter::hit($key, 60);

            app(RecordAudit::class)->handle(AuditEvent::PlatformLoginFailed, $admin, metadata: ['step' => 'two_factor'], actor: Actor::system(), platform: true);

            throw ValidationException::withMessages(['code' => 'The code is invalid.']);
        }

        RateLimiter::clear($key);
        $request->session()->forget(self::PENDING);

        Auth::guard('platform')->login($admin);
        $request->session()->regenerate();

        $admin->forceFill([
            'last_login_at' => now(),
            'two_factor_confirmed_at' => $admin->two_factor_confirmed_at ?? now(),
        ])->save();

        return redirect()->route('platform.dashboard');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('platform')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('platform.login');
    }
}
