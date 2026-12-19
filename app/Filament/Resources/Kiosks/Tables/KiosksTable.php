<?php

namespace App\Filament\Resources\Kiosks\Tables;

use App\Models\Kiosk;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class KiosksTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('last_seen_at', 'desc')
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('status')->badge()
                    ->state(fn (Kiosk $record) => $record->isUsable() ? 'Active' : ($record->revoked_at ? 'Revoked' : 'Expired'))
                    ->color(fn (string $state) => $state === 'Active' ? 'success' : 'danger'),
                TextColumn::make('last_seen_at')->since()->sortable()->placeholder('-'),
                TextColumn::make('last_ip')->label('Last IP')->toggleable(),
                TextColumn::make('pairedBy.email')->label('Paired by')->toggleable(),
                TextColumn::make('expires_at')->dateTime()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                EditAction::make()->label('Rename'),
                Action::make('revoke')
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('The device will stop working right away and must be paired again.')
                    ->visible(fn (Kiosk $record) => $record->revoked_at === null)
                    ->action(fn (Kiosk $record) => $record->revoke()),
            ]);
    }
}
