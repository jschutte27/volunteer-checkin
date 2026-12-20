<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser hardening headers on every response.
 *
 * - No framing by other sites (clickjacking on the admin panel and kiosk).
 * - No MIME sniffing, a privacy-friendly referrer policy, no device APIs.
 * - HSTS when the request arrived over HTTPS (via the proxy/tunnel).
 *
 * A full script CSP is not set: Filament and Livewire rely on inline scripts.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Frame-Options', 'SAMEORIGIN', replace: false);
        $headers->set('X-Content-Type-Options', 'nosniff', replace: false);
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin', replace: false);
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()', replace: false);

        $csp = $headers->get('Content-Security-Policy');
        if ($csp === null) {
            $headers->set('Content-Security-Policy', "frame-ancestors 'self'; base-uri 'self'; object-src 'none'");
        } elseif (! str_contains($csp, 'frame-ancestors')) {
            $headers->set('Content-Security-Policy', rtrim($csp, '; ')."; frame-ancestors 'self'");
        }

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000', replace: false);
        }

        return $response;
    }
}
