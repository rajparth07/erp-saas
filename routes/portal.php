<?php

/*
| Manufacturer portal: /portal/{tenant}/... Loaded with web, auth, verified, tenant,
| portal:manufacturer and tenant.2fa. Register every route in tests/TenantIsolation/registry.php.
*/

use App\Http\Controllers\Portal\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', DashboardController::class)->name('dashboard');
