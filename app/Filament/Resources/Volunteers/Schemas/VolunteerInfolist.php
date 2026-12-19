<?php

namespace App\Filament\Resources\Volunteers\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class VolunteerInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(3)
                    ->schema([
                        TextEntry::make('full_name')->label('Name'),
                        TextEntry::make('email')->placeholder('-'),
                        TextEntry::make('cell_phone')->placeholder('-'),
                        TextEntry::make('home_phone')->placeholder('-'),
                        TextEntry::make('badge_code')->placeholder('-'),
                        IconEntry::make('active')->boolean(),
                        TextEntry::make('defaultMinistry.name')->label('Default area')->placeholder('-'),
                        TextEntry::make('lastMinistry.name')->label('Last area')->placeholder('-'),
                        TextEntry::make('last_checked_in_at')->label('Last check-in')->dateTime()->placeholder('Never'),
                        TextEntry::make('comment')->placeholder('-')->columnSpanFull(),
                    ]),
            ]);
    }
}
