<?php

namespace App\Filament\Resources\Volunteers\Schemas;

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
                        TextInput::make('cell_phone')->tel()->maxLength(50),
                        TextInput::make('home_phone')->tel()->maxLength(50),
                        TextInput::make('badge_code')
                            ->helperText('The value on the volunteer\'s barcode or QR badge.')
                            ->unique(ignoreRecord: true)
                            ->maxLength(255),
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
