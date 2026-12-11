<?php

/*
| Owner/Admin portal: /app/{tenant}/... (system architecture §5.4). Loaded by bootstrap/app.php
| with web, auth, verified, tenant, portal:app and tenant.2fa. Every route here must also be
| registered in tests/TenantIsolation/registry.php.
*/

use App\Http\Controllers\App\DashboardController;
use App\Http\Controllers\App\InvitationController;
use App\Http\Controllers\App\MemberController;
use App\Http\Controllers\App\RoleController;
use App\Http\Controllers\App\SecuritySettingsController;
use App\Http\Controllers\App\TeamController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::get('/', DashboardController::class)->name('dashboard');

Route::get('team', [TeamController::class, 'index'])->name('team.index');
Route::get('roles', [RoleController::class, 'index'])->name('roles.index');

// Changes to team access and security settings need a recent password confirmation.
Route::middleware(RequirePassword::class)->group(function (): void {
    Route::post('team/invitations', [InvitationController::class, 'store'])->name('team.invitations.store');
    Route::delete('team/invitations/{invitation}', [InvitationController::class, 'destroy'])->name('team.invitations.destroy');
    Route::put('team/members/{membership}', [MemberController::class, 'update'])->name('team.members.update');
    Route::post('team/members/{membership}/suspend', [MemberController::class, 'suspend'])->name('team.members.suspend');
    Route::post('team/members/{membership}/reactivate', [MemberController::class, 'reactivate'])->name('team.members.reactivate');

    Route::get('settings/security', [SecuritySettingsController::class, 'edit'])->name('settings.security.edit');
    Route::put('settings/security', [SecuritySettingsController::class, 'update'])->name('settings.security.update');
});
