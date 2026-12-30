<?php

namespace App\Filament\Resources\Volunteers\RelationManagers;

use App\Filament\Concerns\RemembersRowsPerPage;
use App\Filament\Resources\Visits\VisitResource;
use App\Models\Visit;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** A volunteer's full check-in history. */
class VisitsRelationManager extends RelationManager
{
    use RemembersRowsPerPage;

    protected static string $relationship = 'visits';

    protected static ?string $title = 'Check-in history';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('checked_in_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['ministry', 'kiosk', 'checkoutKiosk']))
            ->columns([
                TextColumn::make('checked_in_at')->label('Checked in')->dateTime('D, M j, Y g:i A')->sortable()
                    ->formatStateUsing(fn ($record) => $record->checked_in_at->format($record->hours_only ? 'D, M j, Y' : 'D, M j, Y g:i A')),
                TextColumn::make('checked_out_at')->label('Checked out')->dateTime('g:i A')->placeholder('Here now')
                    ->formatStateUsing(fn ($record) => $record->hours_only ? 'Hours only' : $record->checked_out_at?->format('g:i A')),
                TextColumn::make('duration_minutes')->label('Hours')->sortable()
                    ->formatStateUsing(fn ($state) => $state === null ? null : number_format($state / 60, 2))
                    ->placeholder('-'),
                TextColumn::make('ministry.name')->label('Ministry')->placeholder('-'),
                TextColumn::make('check_in_method')->label('In via')->badge()->placeholder('-')
                    ->formatStateUsing(fn ($record) => $record->checkInLabel()),
                TextColumn::make('checkout_method')->label('Out by')->badge()->placeholder('-')
                    ->formatStateUsing(fn ($record) => $record->checkOutLabel()),
                IconColumn::make('passed_screening')->label('Screening')->boolean(),
            ])
            ->recordUrl(fn (Visit $record) => VisitResource::getUrl('view', ['record' => $record]));
    }
}
