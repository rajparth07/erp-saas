<?php

use App\Http\Controllers\Account\BusinessesController;
use App\Http\Controllers\Account\InvitationResponseController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    // Landing page after sign-in (Fortify home): the user's business, or a list to choose from.
    Route::get('businesses', [BusinessesController::class, 'index'])->name('businesses.index');
    Route::redirect('dashboard', '/businesses')->name('dashboard');
    // Business switcher data, fetched when the switcher is opened.
    Route::get('businesses/switcher', [BusinessesController::class, 'switcher'])->middleware('throttle:60,1')->name('businesses.switcher');
});

// Emailed invitation links (signature checked in the controller, which shows an expired state).
Route::get('invitations/{token}', [InvitationResponseController::class, 'show'])->middleware('throttle:30,1')->name('invitations.show');
Route::post('invitations/{token}/accept', [InvitationResponseController::class, 'accept'])->middleware(['auth', 'verified', 'throttle:10,1'])->name('invitations.accept');
Route::post('invitations/{token}/register', [InvitationResponseController::class, 'register'])->middleware(['guest', 'throttle:6,1'])->name('invitations.register');

require __DIR__.'/settings.php';
