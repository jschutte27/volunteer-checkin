<?php

namespace App\Services;

use App\Models\Kiosk;
use App\Models\KioskPairing;
use App\Models\User;
use App\Support\CheckInSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class KioskPairingService
{
    public function __construct(private CheckInSettings $settings) {}

    public function start(string $secret, ?string $ip = null, ?string $userAgent = null): KioskPairing
    {
        return KioskPairing::create([
            // Short code shown under the QR code so an admin can confirm they
            // are approving the device in front of them.
            'code' => strtoupper(Str::random(6)),
            'secret_hash' => hash('sha256', $secret),
            'requested_ip' => $ip,
            'requested_user_agent' => $userAgent ? mb_substr($userAgent, 0, 500) : null,
            'expires_at' => now()->addMinutes($this->settings->kioskPairingTtlMinutes()),
        ]);
    }

    public function approve(KioskPairing $pairing, User $admin, string $kioskName): Kiosk
    {
        return DB::transaction(function () use ($pairing, $admin, $kioskName) {
            $pairing = KioskPairing::lockForUpdate()->findOrFail($pairing->id);
            abort_unless($pairing->isPending(), 410, 'This pairing request has expired or was already used.');

            $kiosk = Kiosk::create(['name' => $kioskName, 'paired_by' => $admin->id]);

            $pairing->update([
                'kiosk_id' => $kiosk->id,
                'approved_by' => $admin->id,
                'approved_at' => now(),
            ]);

            return $kiosk;
        });
    }

    /**
     * Called by the polling kiosk. Returns a new plain-text device token once
     * the request has been approved, and only to the browser session holding the pairing secret.
     */
    public function claim(KioskPairing $pairing, string $secret): ?string
    {
        return DB::transaction(function () use ($pairing, $secret) {
            $pairing = KioskPairing::lockForUpdate()->find($pairing->id);

            if (! $pairing
                || $pairing->approved_at === null
                || $pairing->claimed_at !== null
                || $pairing->kiosk === null
                || ! hash_equals($pairing->secret_hash, hash('sha256', $secret))) {
                return null;
            }

            // Allow a short grace period after approval even if the QR code has expired.
            if ($pairing->approved_at->lt(now()->subMinutes($this->settings->kioskPairingTtlMinutes()))) {
                return null;
            }

            $token = Str::random(64);

            $pairing->kiosk->forceFill([
                'token_hash' => Kiosk::hashToken($token),
                'paired_at' => now(),
                'last_seen_at' => now(),
                'expires_at' => now()->addDays($this->settings->kioskTokenTtlDays()),
            ])->save();

            $pairing->update(['claimed_at' => now()]);

            return $token;
        });
    }
}
