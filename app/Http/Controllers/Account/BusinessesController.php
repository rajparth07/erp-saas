<?php

namespace App\Http\Controllers\Account;

use App\Domain\Tenancy\Actions\ListUserMemberships;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Http\Controllers\Controller;
use App\Http\Support\Navigation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Where a user lands after signing in: straight into their business if they have exactly one,
 * otherwise a list to choose from (the full business switcher is milestone 2.5).
 */
final class BusinessesController extends Controller
{
    public function index(Request $request, ListUserMemberships $memberships): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $list = $memberships->handle($user);

        if ($list->count() === 1 && ! $request->boolean('choose')) {
            /** @var TenantMembership $only */
            $only = $list->first();

            return redirect(Navigation::entryUrl($only->tenant ?? throw new \LogicException, $only));
        }

        return Inertia::render('businesses/index', [
            'businesses' => $list->map(function (TenantMembership $membership): array {
                /** @var Tenant $tenant */
                $tenant = $membership->tenant;

                return [
                    'name' => $tenant->name,
                    'slug' => $tenant->slug,
                    'url' => Navigation::entryUrl($tenant, $membership),
                ];
            })->values(),
        ]);
    }
}
