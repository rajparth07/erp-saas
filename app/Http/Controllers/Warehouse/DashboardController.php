<?php

namespace App\Http\Controllers\Warehouse;

use App\Domain\Tenancy\Models\Tenant;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Warehouse/Dispatch portal home. Shows no figures yet: work queues arrive with inventory and shipping (3.8, 4.1),
 * and figures are never hard-coded.
 */
final class DashboardController extends Controller
{
    public function __invoke(Tenant $tenant): Response
    {
        return Inertia::render('warehouse/dashboard');
    }
}
