<?php

namespace App\Filament\Resources\Visits\Schemas;

use App\Models\Visit;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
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
                Toggle::make('hours_only')
                    ->label('Hours only')
                    ->helperText('Entered as a number of hours, without real times: stored from midnight that day. Turn off after entering real times.')
                    ->inline(false),
                Select::make('checkout_method')
                    ->options(Visit::checkoutMethods())
                    ->default(Visit::CHECKOUT_ADMIN),
                Textarea::make('comment')->columnSpanFull(),
            ]);
    }
}
