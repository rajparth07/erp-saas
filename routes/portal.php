<?php

/*
| Manufacturer portal: /portal/{tenant}/... Loaded with web, auth, verified, tenant,
| portal:manufacturer and tenant.2fa. Register every route in tests/TenantIsolation/registry.php.
*/

use App\Http\Controllers\Portal\DashboardController;
use App\Http\Controllers\Portal\NotificationController;
use Illuminate\Support\Facades\Route;

Route::get('/', DashboardController::class)->name('dashboard');

// In-app notifications of the signed-in user in this business.
Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification')->name('notifications.read');
