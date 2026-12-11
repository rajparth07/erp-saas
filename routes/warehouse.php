<?php

/*
| Warehouse/Dispatch portal: /warehouse/{tenant}/... Loaded with web, auth, verified, tenant,
| portal:warehouse and tenant.2fa. Per-warehouse scoping is added with warehouses in milestone
| 3.8. Register every route in tests/TenantIsolation/registry.php.
*/

use App\Http\Controllers\Warehouse\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', DashboardController::class)->name('dashboard');
