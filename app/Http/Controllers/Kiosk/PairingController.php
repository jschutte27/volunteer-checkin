<?php

namespace App\Http\Controllers\Kiosk;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureKiosk;
use App\Models\Kiosk;
use App\Models\KioskPairing;
use App\Services\KioskPairingService;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * The unpaired-kiosk side of QR pairing.
 */
class PairingController extends Controller
{
    private const SESSION_KEY = 'kiosk_pairing';

    public function __construct(private KioskPairingService $pairings) {}

    public function show(Request $request)
    {
        if (Kiosk::findByToken($request->cookie(config('checkin.kiosk.cookie')))) {
            return redirect()->route('kiosk');
        }

        $pairing = $this->currentPairing($request);

        if (! $pairing || ! $pairing->isPending()) {
            $secret = Str::random(40);
            $pairing = $this->pairings->start($secret, $request->ip(), $request->userAgent());
            $request->session()->put(self::SESSION_KEY, ['id' => $pairing->id, 'secret' => $secret]);
        }

        $approveUrl = route('kiosk-pairings.approve', $pairing);

        $qr = (new QRCode(new QROptions([
            'outputBase64' => false,
            'svgViewBox' => true,
            'addQuietzone' => true,
        ])))->render($approveUrl);

        return view('kiosk.pair', [
            'pairing' => $pairing,
            'qrSvg' => $qr,
            'approveUrl' => $approveUrl,
        ]);
    }

    public function status(Request $request): JsonResponse
    {
        $pairing = $this->currentPairing($request);

        if (! $pairing) {
            return response()->json(['state' => 'missing']);
        }

        if ($pairing->approved_at) {
            $token = $this->pairings->claim($pairing, $request->session()->get(self::SESSION_KEY.'.secret'));

            if ($token) {
                $request->session()->forget(self::SESSION_KEY);
                Cookie::queue(EnsureKiosk::makeCookie($token));

                return response()->json(['state' => 'paired', 'redirect' => route('kiosk')]);
            }

            return response()->json(['state' => 'missing']);
        }

        return response()->json([
            'state' => $pairing->isExpired() ? 'expired' : 'pending',
        ]);
    }

    private function currentPairing(Request $request): ?KioskPairing
    {
        $id = $request->session()->get(self::SESSION_KEY.'.id');

        return $id ? KioskPairing::find($id) : null;
    }
}
