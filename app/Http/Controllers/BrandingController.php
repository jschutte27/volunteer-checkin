<?php

namespace App\Http\Controllers;

use App\Support\Branding;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BrandingController extends Controller
{
    public function logo(Request $request, Branding $branding): Response
    {
        $logo = $branding->logo();
        abort_unless($logo, 404);

        return response($logo['data'], 200, [
            'Content-Type' => $logo['mime'],
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
            // The URL carries a content hash (?v=…), so it can be cached for a long time.
            'Cache-Control' => $request->has('v') ? 'public, max-age=31536000, immutable' : 'public, max-age=300',
        ]);
    }
}
