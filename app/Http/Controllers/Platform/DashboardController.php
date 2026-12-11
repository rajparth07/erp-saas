<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Platform admin home. Tenant, plan and integration views arrive with their milestones; tenant
 * data is reached only through an explicit, audited bypass.
 */
final class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('platform/dashboard');
    }
}
