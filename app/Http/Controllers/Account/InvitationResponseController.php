<?php

namespace App\Http\Controllers\Account;

use App\Concerns\PasswordValidationRules;
use App\Domain\Identity\Actions\AcceptInvitation;
use App\Domain\Identity\Actions\FindInvitation;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Identity\Models\Invitation;
use App\Domain\Tenancy\Models\Tenant;
use App\Http\Controllers\Controller;
use App\Http\Support\Navigation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The emailed invitation link. Guests sign in or create an account for the invited email; signed-in
 * users accept if the invitation is for their email. Creating an account through the link verifies
 * the email address, since only its owner received the link.
 */
final class InvitationResponseController extends Controller
{
    use PasswordValidationRules;

    public function show(Request $request, string $token, FindInvitation $find): Response
    {
        $invitation = $find->handle($token);
        $state = $this->state($request, $invitation);
        $tenant = $invitation?->tenant;

        // After signing in, Fortify sends the user back to this link.
        if ($state === 'guest') {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        /** @var User|null $user */
        $user = $request->user();

        return Inertia::render('invitations/show', [
            'state' => $state,
            'token' => $state === 'invalid' ? null : $token,
            'invitation' => $state === 'invalid' || $invitation === null || ! $tenant instanceof Tenant ? null : [
                'business' => $tenant->name,
                'email' => $invitation->email,
                'role' => SystemRole::tryFrom($invitation->role_name)?->label() ?? $invitation->role_name,
                'expires_at' => $invitation->expires_at->toIso8601String(),
                'account_exists' => User::query()->where('email', $invitation->email)->exists(),
            ],
            'signedInAs' => $user?->email,
        ]);
    }

    public function accept(Request $request, string $token, FindInvitation $find, AcceptInvitation $accept): RedirectResponse
    {
        $invitation = $find->handle($token) ?? throw ValidationException::withMessages(['invitation' => 'This invitation is no longer valid.']);

        /** @var User $user */
        $user = $request->user();
        $membership = $accept->handle($invitation, $user);

        return redirect(Navigation::entryUrl($invitation->tenant ?? throw new \LogicException, $membership));
    }

    public function register(Request $request, string $token, FindInvitation $find, AcceptInvitation $accept): RedirectResponse
    {
        $invitation = $find->handle($token);

        if ($invitation === null || ! $invitation->isPending()) {
            throw ValidationException::withMessages(['invitation' => 'This invitation is no longer valid.']);
        }

        if (User::query()->where('email', $invitation->email)->exists()) {
            throw ValidationException::withMessages(['email' => 'An account with this email already exists. Sign in to accept.']);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'password' => $this->passwordRules(),
        ]);

        [$user, $membership] = DB::transaction(function () use ($data, $invitation, $accept): array {
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => Str::lower($invitation->email),
                'password' => $data['password'],
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();

            return [$user, $accept->handle($invitation, $user)];
        });

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect(Navigation::entryUrl($invitation->tenant ?? throw new \LogicException, $membership));
    }

    /**
     * invalid | expired | guest | wrong_account | ready
     */
    private function state(Request $request, ?Invitation $invitation): string
    {
        if ($invitation === null) {
            return 'invalid';
        }

        // A known invitation that can no longer be used: link expired or altered, already used,
        // revoked, or the business is not active.
        if (! $request->hasValidSignature() || ! $invitation->isPending() || ! $invitation->tenant?->status->allowsAccess()) {
            return 'expired';
        }

        /** @var User|null $user */
        $user = $request->user();

        if ($user === null) {
            return 'guest';
        }

        return Str::lower($user->email) === Str::lower($invitation->email) ? 'ready' : 'wrong_account';
    }
}
