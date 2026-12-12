<?php

namespace App\Http\Controllers\App;

use App\Domain\Audit\Actions\RecordAudit;
use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Tenancy\Models\Tenant;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Business security settings: whether every member must use two-factor authentication.
 */
final class SecuritySettingsController extends Controller
{
    public function edit(Tenant $tenant): Response
    {
        Gate::authorize('manageSettings', $tenant);

        return Inertia::render('app/settings/security', [
            'requireTwoFactor' => (bool) ($tenant->settings['security']['require_two_factor'] ?? false),
        ]);
    }

    public function update(Request $request, Tenant $tenant, RecordAudit $audit): RedirectResponse
    {
        Gate::authorize('manageSettings', $tenant);

        $require = $request->validate(['require_two_factor' => ['required', 'boolean']])['require_two_factor'];

        /** @var User $user */
        $user = $request->user();

        if ($require && $user->two_factor_confirmed_at === null) {
            throw ValidationException::withMessages([
                'require_two_factor' => 'Set up two-factor authentication on your own account first.',
            ]);
        }

        $settings = $tenant->settings;
        $before = (bool) ($settings['security']['require_two_factor'] ?? false);
        $settings['security']['require_two_factor'] = (bool) $require;
        $tenant->settings = $settings;
        $tenant->save();

        if ($before !== (bool) $require) {
            $audit->handle(AuditEvent::SecuritySettingsChanged, $tenant, old: ['require_two_factor' => $before], new: ['require_two_factor' => (bool) $require]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Security settings saved.']);

        return back();
    }
}
