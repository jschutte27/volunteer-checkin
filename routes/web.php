<?php

use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\BrandingController;
use App\Http\Controllers\Kiosk\ApprovePairingController;
use App\Http\Controllers\Kiosk\PairingController;
use App\Http\Middleware\EnsureKiosk;
use App\Livewire\KioskScreen;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/kiosk');

// Public: the configured logo (shown on the kiosk before pairing, and on the admin sign-in page).
Route::get('/branding/logo', [BrandingController::class, 'logo'])->name('branding.logo');

// Admin sign-in (Google only).
Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])->name('auth.google');
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');

// Kiosk: QR pairing for unpaired devices.
Route::get('/kiosk/pair', [PairingController::class, 'show'])->name('kiosk.pair');
Route::get('/kiosk/pair/status', [PairingController::class, 'status'])
    ->middleware('throttle:60,1')
    ->name('kiosk.pair.status');

// Kiosk: the check-in screen, for paired devices only.
Route::livewire('/kiosk', KioskScreen::class)
    ->middleware(EnsureKiosk::class)
    ->name('kiosk');

// Admin approves a kiosk by scanning its QR code (opens on the admin's phone).
Route::middleware('auth')->group(function () {
    Route::get('/kiosk-pairings/{pairing}', [ApprovePairingController::class, 'show'])->name('kiosk-pairings.approve');
    Route::post('/kiosk-pairings/{pairing}', [ApprovePairingController::class, 'store'])->name('kiosk-pairings.store');
});
