<?php

namespace App\Http\Controllers\App;

use App\Domain\Identity\Actions\InviteMember;
use App\Domain\Identity\Actions\RevokeInvitation;
use App\Domain\Identity\Models\Invitation;
use App\Domain\Tenancy\Models\Tenant;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\InviteMemberRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

final class InvitationController extends Controller
{
    public function store(InviteMemberRequest $request, Tenant $tenant, InviteMember $action): RedirectResponse
    {
        Gate::authorize('create', Invitation::class);

        /** @var User $inviter */
        $inviter = $request->user();
        $action->handle((string) $request->validated('email'), (string) $request->validated('role'), $request->portals(), $inviter);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Invitation sent.']);

        return back();
    }

    public function destroy(Tenant $tenant, Invitation $invitation, RevokeInvitation $action): RedirectResponse
    {
        Gate::authorize('delete', $invitation);

        $action->handle($invitation);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Invitation revoked.']);

        return back();
    }
}
