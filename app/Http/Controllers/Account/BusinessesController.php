<?php

namespace App\Http\Controllers\Account;

use App\Domain\Tenancy\Actions\ListUserMemberships;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Http\Controllers\Controller;
use App\Http\Support\Navigation;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The businesses a user can open. index() is where a user lands after signing in: straight into
 * their business if they have exactly one, otherwise a list to choose from. switcher() feeds the
 * business switcher in the portal top bar; it is fetched only when the switcher is opened, because
 * listing memberships across businesses is an audited tenant-filter bypass.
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
            'businesses' => $list->map(fn (TenantMembership $membership): array => $this->describe($membership))->values(),
        ]);
    }

    public function switcher(Request $request, ListUserMemberships $memberships): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'businesses' => $memberships->handle($user)
                ->map(fn (TenantMembership $membership): array => $this->describe($membership))
                ->values(),
        ]);
    }

    /**
     * Only what the switcher shows: the business's name, slug and status, and the portals this
     * membership may open. Nothing about other members or the business's data.
     *
     * @return array{name: string, slug: string, status: string, url: string, portals: list<array{key: string, label: string, url: string}>}
     */
    private function describe(TenantMembership $membership): array
    {
        /** @var Tenant $tenant */
        $tenant = $membership->tenant;

        return [
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'status' => $tenant->status->value,
            'url' => Navigation::entryUrl($tenant, $membership),
            'portals' => Navigation::portals($tenant, $membership),
        ];
    }
}
