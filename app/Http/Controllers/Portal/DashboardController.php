<?php

namespace App\Http\Controllers\Portal;

use App\Domain\Tenancy\Models\Tenant;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Manufacturer portal home. Shows no figures yet: batch data arrives with production (3.7),
 * and figures are never hard-coded.
 */
final class DashboardController extends Controller
{
    public function __invoke(Tenant $tenant): Response
    {
        return Inertia::render('portal/dashboard');
    }
}
