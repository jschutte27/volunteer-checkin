<?php

use App\Http\Controllers\Volunteer\EmailCodeController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\BrandingController;
use App\Http\Controllers\Kiosk\ApprovePairingController;
use App\Http\Controllers\Kiosk\PairingController;
use App\Http\Middleware\EnsureKiosk;
use App\Http\Middleware\EnsureVolunteer;
use App\Livewire\VolunteerScreen;
use App\Models\Kiosk;
use App\Support\VolunteerSession;
use App\Livewire\KioskScreen;
use Illuminate\Support\Facades\Route;

// Paired kiosks go to the kiosk; everyone else (volunteers' phones) to self check-in.
Route::get('/', fn () => Kiosk::findByToken(request()->cookie(config('checkin.kiosk.cookie')))
    ? redirect()->route('kiosk')
    : redirect()->route('volunteer'));

// Public: the configured logo (shown on the kiosk before pairing, and on the admin sign-in page).
Route::get('/branding/logo', [BrandingController::class, 'logo'])->name('branding.logo');

// Admin sign-in (Google only).
Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])->name('auth.google');
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');

// Volunteer self check-in on their own phone (Google sign-in, separate from admin).
Route::get('/auth/google/volunteer', [GoogleAuthController::class, 'redirectVolunteer'])->name('auth.google.volunteer');
Route::get('/me/sign-in', fn () => app(VolunteerSession::class)->check()
    ? redirect()->route('volunteer')
    : view('volunteer.sign-in'))->name('volunteer.sign-in');
Route::post('/me/sign-in/email', [EmailCodeController::class, 'send'])->name('volunteer.code.send');
Route::get('/me/sign-in/code', [EmailCodeController::class, 'show'])->name('volunteer.code');
Route::post('/me/sign-in/code', [EmailCodeController::class, 'verify'])->name('volunteer.code.verify');
Route::post('/me/sign-out', function () {
    app(VolunteerSession::class)->logout();

    return redirect()->route('volunteer.sign-in');
})->name('volunteer.sign-out');
Route::livewire('/me', VolunteerScreen::class)
    ->middleware(EnsureVolunteer::class)
    ->name('volunteer');

// Kiosk: QR pairing for unpaired devices.
Route::get('/kiosk/pair', [PairingController::class, 'show'])->middleware('throttle:kiosk-pair')->name('kiosk.pair');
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
