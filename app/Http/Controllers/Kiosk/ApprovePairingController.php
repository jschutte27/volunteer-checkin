<?php

namespace App\Http\Controllers\Kiosk;

use App\Http\Controllers\Controller;
use App\Models\KioskPairing;
use App\Services\KioskPairingService;
use Illuminate\Http\Request;

/**
 * The admin side of QR pairing: the URL inside the QR code, opened on the
 * admin's phone. Requires a signed-in admin.
 */
class ApprovePairingController extends Controller
{
    public function show(Request $request, KioskPairing $pairing)
    {
        abort_unless($request->user()?->isAdmin(), 403);

        return view('kiosk.approve', ['pairing' => $pairing]);
    }

    public function store(Request $request, KioskPairing $pairing, KioskPairingService $pairings)
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string'],
        ]);

        if (! hash_equals($pairing->code, strtoupper(trim($data['code'])))) {
            return back()->withInput()->withErrors(['code' => 'That code does not match the one on the kiosk screen.']);
        }

        $kiosk = $pairings->approve($pairing, $request->user(), $data['name']);

        return view('kiosk.approved', ['kiosk' => $kiosk]);
    }
}
