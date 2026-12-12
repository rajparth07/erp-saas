<?php

namespace App\Http\Controllers\Portal;

use App\Domain\Tenancy\Models\Tenant;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Manufacturer portal home. Shows only the manufacturer's own work: batches, stage updates and QC
 * submissions arrive with manufacturers (3.6) and production (3.7). Never customer, financial,
 * payment or other business-wide data; figures are never hard-coded. The unread notification
 * count is shared with every portal page.
 */
final class DashboardController extends Controller
{
    public function __invoke(Tenant $tenant): Response
    {
        return Inertia::render('portal/dashboard');
    }
}
