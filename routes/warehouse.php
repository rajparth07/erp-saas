<?php

/*
| Warehouse/Dispatch portal: /warehouse/{tenant}/... Loaded with web, auth, verified, tenant,
| portal:warehouse and tenant.2fa. Per-warehouse scoping is added with warehouses in milestone
| 3.8. Register every route in tests/TenantIsolation/registry.php.
*/

use App\Http\Controllers\Warehouse\DashboardController;
use App\Http\Controllers\Warehouse\NotificationController;
use Illuminate\Support\Facades\Route;

Route::get('/', DashboardController::class)->name('dashboard');

// In-app notifications of the signed-in user in this business.
Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification')->name('notifications.read');
