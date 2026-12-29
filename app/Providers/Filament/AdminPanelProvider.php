<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\GoogleLogin;
use App\Support\Branding;
use App\Http\Controllers\ReportPrintController;
use Filament\Http\Middleware\Authenticate;
use Illuminate\Support\Facades\Route;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(GoogleLogin::class)
            // Import results (and other background jobs) are reported in the bell menu.
            ->databaseNotifications()
            ->databaseNotificationsPolling('15s')
            ->brandName(fn () => app(Branding::class)->title())
            ->brandLogo(fn () => app(Branding::class)->logoUrl())
            ->brandLogoHeight('2.75rem')
            ->navigationGroups(['Settings'])
            ->colors(fn () => ['primary' => Color::hex(app(Branding::class)->color())])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            // Printable reports: a plain page, behind the same admin sign-in.
            ->authenticatedRoutes(fn () => Route::get('reports/print', ReportPrintController::class)->name('reports.print'));
    }
}
