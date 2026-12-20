<?php

use App\Services\CheckInService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Legacy "/AUTOCHECK": close visits left open too long.
Artisan::command('checkin:auto-checkout {--minutes= : Override the configured limit}', function (CheckInService $service) {
    $minutes = $this->option('minutes') !== null ? (int) $this->option('minutes') : null;
    $count = $service->autoCheckOut('scheduler', $minutes);
    $this->info("Checked out {$count} open visit(s).");
})->purpose('Check out volunteers who forgot to check out');

Schedule::command('checkin:auto-checkout')->everyFifteenMinutes()->withoutOverlapping();

// Clean up expired QR pairing requests.
Schedule::call(fn () => \App\Models\KioskPairing::where('expires_at', '<', now()->subDay())->delete())->daily();
Schedule::call(fn () => \App\Models\VolunteerLoginCode::where('expires_at', '<', now()->subDay())->delete())->daily();
Schedule::call(fn () => \App\Models\VolunteerDevice::where('expires_at', '<', now())->delete())->daily();
