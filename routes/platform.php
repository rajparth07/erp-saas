<?php

/*
| Platform admin interface: /platform/... Loaded with the `platform` middleware group (own session
| cookie, `platform` guard). Never shares sessions or accounts with business users.
*/

use App\Http\Controllers\Platform\AuthController;
use App\Http\Controllers\Platform\DashboardController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest:platform')->group(function (): void {
    Route::get('login', [AuthController::class, 'create'])->name('login');
    Route::post('login', [AuthController::class, 'store'])->name('login.store');
    Route::get('two-factor', [AuthController::class, 'twoFactor'])->name('two-factor.create');
    Route::post('two-factor', [AuthController::class, 'verifyTwoFactor'])->name('two-factor.store');
});

Route::middleware('auth:platform')->group(function (): void {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::post('logout', [AuthController::class, 'destroy'])->name('logout');
});
