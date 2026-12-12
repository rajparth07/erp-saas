<?php

namespace App\Http\Controllers\Warehouse;

use App\Domain\Tenancy\Models\Tenant;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Warehouse/Dispatch portal home. Receiving, picking, packing and dispatch queues for the user's
 * warehouses arrive with inventory and warehouses (3.8) and shipping (4.2). No customer payment or
 * financial data; figures are never hard-coded. The unread notification count is shared with
 * every portal page.
 */
final class DashboardController extends Controller
{
    public function __invoke(Tenant $tenant): Response
    {
        return Inertia::render('warehouse/dashboard');
    }
}
