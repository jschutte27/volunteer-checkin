<?php

namespace App\Providers;

use App\Support\Branding;
use App\Support\CheckInSettings;
use App\Support\Settings;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Scoped: one settings cache per request/job.
        $this->app->scoped(Settings::class);
        $this->app->scoped(Branding::class);
        $this->app->scoped(CheckInSettings::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // TLS ends at the ingress/tunnel, so build https links (OAuth redirect,
        // kiosk QR code) whenever the public URL is https.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // Kiosk and pairing pages show the configured logo, title and tagline.
        View::composer(['layouts.kiosk', 'layouts.plain', 'livewire.kiosk-screen'], function ($view) {
            $view->with('branding', app(Branding::class));
        });
    }
}
