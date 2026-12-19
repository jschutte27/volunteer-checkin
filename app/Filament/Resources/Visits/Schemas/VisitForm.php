<?php

namespace App\Filament\Resources\Visits\Schemas;

use App\Models\Visit;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;

class VisitForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('volunteer_id')
                    ->relationship('volunteer', 'last_name')
                    ->getOptionLabelFromRecordUsing(fn ($record) => "{$record->last_name}, {$record->first_name}")
                    ->searchable(['first_name', 'last_name'])
                    ->required(),
                Select::make('ministry_id')
                    ->label('Ministry')
                    ->relationship('ministry', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                DateTimePicker::make('checked_in_at')->required()->default(now())->seconds(false),
                DateTimePicker::make('checked_out_at')->seconds(false)->after('checked_in_at'),
                Select::make('checkout_method')
                    ->options([
                        Visit::CHECKOUT_KIOSK => 'Kiosk',
                        Visit::CHECKOUT_SELF => 'Phone',
                        Visit::CHECKOUT_ADMIN => 'Admin',
                        Visit::CHECKOUT_AUTO => 'Auto',
                        Visit::CHECKOUT_SCREENING => 'Failed screening',
                    ])
                    ->default(Visit::CHECKOUT_ADMIN),
                Textarea::make('comment')->columnSpanFull(),
            ]);
    }
}
