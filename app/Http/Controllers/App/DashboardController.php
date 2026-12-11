<?php

namespace App\Http\Controllers\App;

use App\Domain\Tenancy\Models\Tenant;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Owner/Admin portal home. Shows no figures yet: dashboard data arrives with its modules (3.9),
 * and figures are never hard-coded.
 */
final class DashboardController extends Controller
{
    public function __invoke(Tenant $tenant): Response
    {
        return Inertia::render('app/dashboard');
    }
}
