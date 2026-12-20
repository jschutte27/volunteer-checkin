<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // HTTPS is terminated by the ingress/tunnel in front of the container.
        // Trust X-Forwarded-* only from Docker networks and localhost by default
        // (see App\Support\Proxies), so clients connecting directly can't fake
        // their IP. Override with TRUSTED_PROXIES (comma-separated
        // IPs/CIDRs, or "*" to trust everyone, which is unsafe if the port is reachable).
        $middleware->trustProxies(at: env('TRUSTED_PROXIES') ?: \App\Support\Proxies::DEFAULT);

        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        // The kiosk device cookie holds a secret, so keep it encrypted (the default),
        // and send guests to the Google sign-in page.
        $middleware->redirectGuestsTo(fn () => route('filament.admin.auth.login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
