<?php

namespace App\Http\Controllers\App;

use App\Domain\Identity\Actions\ReactivateMember;
use App\Domain\Identity\Actions\SuspendMember;
use App\Domain\Identity\Actions\UpdateMemberAccess;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\UpdateMemberRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

final class MemberController extends Controller
{
    public function update(UpdateMemberRequest $request, Tenant $tenant, TenantMembership $membership, UpdateMemberAccess $action): RedirectResponse
    {
        Gate::authorize('update', $membership);

        /** @var User $actor */
        $actor = $request->user();
        $action->handle($membership, (string) $request->validated('role'), $request->portals(), $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Member updated.']);

        return back();
    }

    public function suspend(Request $request, Tenant $tenant, TenantMembership $membership, SuspendMember $action): RedirectResponse
    {
        Gate::authorize('suspend', $membership);

        /** @var User $actor */
        $actor = $request->user();
        $action->handle($membership, $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Member suspended.']);

        return back();
    }

    public function reactivate(Request $request, Tenant $tenant, TenantMembership $membership, ReactivateMember $action): RedirectResponse
    {
        Gate::authorize('suspend', $membership);

        /** @var User $actor */
        $actor = $request->user();
        $action->handle($membership, $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Member reactivated.']);

        return back();
    }
}
