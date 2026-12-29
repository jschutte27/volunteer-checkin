<?php

namespace App\Filament\Resources\Volunteers\Schemas;

use App\Support\CheckInSettings;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class VolunteerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Volunteer')->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        TextInput::make('first_name')->required()->maxLength(255),
                        TextInput::make('last_name')->required()->maxLength(255),
                        TextInput::make('email')->label('Email address')->email()->maxLength(255)
                            ->helperText('Used to sign in to check in themselves, with Google or an email code. Family members may share one.'),
                        Toggle::make('remote_login')->label('Allow remote sign-in')->default(false)->inline(false)
                            ->helperText('Lets them sign in with this email to check in on their own device. Kiosk check-in works either way.'),
                        TextInput::make('cell_phone')->tel()->maxLength(50),
                        TextInput::make('home_phone')->tel()->maxLength(50),
                        TextInput::make('badge_code')
                            ->helperText(fn () => 'The value on the volunteer\'s barcode or QR badge.'
                                .(app(CheckInSettings::class)->autoBadgeNumbers() ? ' Leave blank to give them the next badge number.' : ''))
                            ->unique(ignoreRecord: true)
                            ->maxLength(255),
                        TextInput::make('emergency_contact_name')->maxLength(255),
                        TextInput::make('emergency_contact_phone')->tel()->maxLength(50),
                        Select::make('default_ministry_id')
                            ->label('Default ministry')
                            ->relationship('defaultMinistry', 'name', fn ($query) => $query->active()->ordered())
                            ->searchable()
                            ->preload(),
                        Toggle::make('active')->default(true)->inline(false),
                        Textarea::make('comment')->columnSpanFull(),
                    ]),
            ]);
    }
}
