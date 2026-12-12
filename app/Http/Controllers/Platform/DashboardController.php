<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Platform\Models\PlatformAdmin;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Platform admin home: the state of the SaaS platform itself, from live queries. Only platform-
 * level records are counted (businesses by status, platform admins); no business's own data
 * (members, orders, customers, finances) is read here. Plans, subscriptions and
 * integration health arrive with their milestones.
 */
final class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        $byStatus = Tenant::query()->pluck('status')->countBy(fn (TenantStatus $status) => $status->value);

        return Inertia::render('platform/dashboard', [
            'businesses' => [
                'total' => (int) $byStatus->sum(),
                'by_status' => array_map(fn (TenantStatus $status) => [
                    'status' => $status->value,
                    'total' => (int) ($byStatus[$status->value] ?? 0),
                ], TenantStatus::cases()),
            ],
            'platform_admins' => PlatformAdmin::query()->count(),
        ]);
    }
}
