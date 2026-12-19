<?php

namespace App\Http\Middleware;

use App\Models\Kiosk;
use App\Support\CheckInSettings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only lets paired kiosk devices through. Unpaired browsers are sent to the
 * QR pairing screen. The device token's expiry slides forward with use.
 */
class EnsureKiosk
{
    public const ATTRIBUTE = 'kiosk';

    public function handle(Request $request, Closure $next): Response
    {
        $cookieName = config('checkin.kiosk.cookie');
        $token = $request->cookie($cookieName);
        $kiosk = Kiosk::findByToken(is_string($token) ? $token : null);

        if (! $kiosk) {
            if ($token) {
                Cookie::queue(Cookie::forget($cookieName));
            }

            return $request->expectsJson() || $request->hasHeader('X-Livewire')
                ? abort(401, 'This device is not a paired kiosk.')
                : redirect()->route('kiosk.pair');
        }

        // Refresh at most every 5 minutes to avoid a DB write on every request.
        if ($kiosk->last_seen_at === null || $kiosk->last_seen_at->lt(now()->subMinutes(5))) {
            $ttlDays = app(CheckInSettings::class)->kioskTokenTtlDays();
            $kiosk->forceFill([
                'last_seen_at' => now(),
                'last_ip' => $request->ip(),
                'expires_at' => now()->addDays($ttlDays),
            ])->save();

            Cookie::queue(self::makeCookie($token));
        }

        $request->attributes->set(self::ATTRIBUTE, $kiosk);

        return $next($request);
    }

    public static function makeCookie(string $token): \Symfony\Component\HttpFoundation\Cookie
    {
        return Cookie::make(
            name: config('checkin.kiosk.cookie'),
            value: $token,
            minutes: app(CheckInSettings::class)->kioskTokenTtlDays() * 24 * 60,
            httpOnly: true,
            secure: request()->isSecure() || config('session.secure'),
            sameSite: 'lax',
        );
    }
}
