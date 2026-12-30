<?php

namespace App\Providers;

use Filament\Tables\Table;
use App\Support\Branding;
use App\Support\CheckInSettings;
use App\Support\MailSettings;
use App\Support\Settings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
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
        $this->app->scoped(MailSettings::class);

        // "database" queue that inserts bulk dispatches (CSV imports) in
        // batches, so one statement can't exceed MySQL's max_allowed_packet.
        $this->app->afterResolving('queue', function ($manager) {
            $manager->extend('database', fn () => new \App\Queue\ChunkedDatabaseConnector($this->app['db']));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Every admin table offers up to 100 rows per page (the choice is remembered per admin).
        Table::configureUsing(fn (Table $table) => $table->paginated([10, 25, 50, 100]));

        // TLS ends at the ingress/tunnel, so build https links (OAuth redirect,
        // kiosk QR code) whenever the public URL is https.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // Each unpaired, cookie-less visit to /kiosk/pair creates a pairing
        // request row, so limit how fast one address can do that.
        RateLimiter::for('kiosk-pair', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        // SMTP settings saved in the admin panel override MAIL_* env vars.
        // Applied only when mail is first used, so normal requests skip it.
        $this->app->resolving('mail.manager', function () {
            try {
                $this->app->make(MailSettings::class)->apply();
            } catch (\Throwable $e) {
                report($e); // e.g. settings table not migrated yet: keep env config
            }
        });

        // Kiosk and pairing pages show the configured logo, title and tagline.
        View::composer(['layouts.kiosk', 'layouts.plain', 'livewire.kiosk-screen'], function ($view) {
            $view->with('branding', app(Branding::class));
        });
    }
}
