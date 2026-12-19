<?php

namespace App\Filament\Pages\Auth;

use Filament\Actions\Action;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Alignment;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Replaces Filament's email/password form with a single "Sign in with Google" button.
 */
class GoogleLogin extends Login
{
    public function content(Schema $schema): Schema
    {
        $error = session('oauth_error');

        return $schema->components(array_values(array_filter([
            $error ? Text::make($error)->color('danger') : null,
            Text::make('Admin access is limited to approved Google accounts.'),
            Actions::make([
                Action::make('google')
                    ->label('Sign in with Google')
                    ->icon('heroicon-o-arrow-right-end-on-rectangle')
                    ->color(Color::Blue)
                    ->size('lg')
                    ->url(route('auth.google')),
            ])->alignment(Alignment::Center)->fullWidth(),
        ])));
    }

    // Password sign-in is disabled.
    public function authenticate(): ?LoginResponse
    {
        abort(404);
    }

    public function getHeading(): string|Htmlable|null
    {
        return 'Volunteer Check-In Admin';
    }
}
