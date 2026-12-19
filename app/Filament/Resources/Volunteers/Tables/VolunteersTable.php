<?php

namespace App\Filament\Resources\Volunteers\Tables;

use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Illuminate\Database\Eloquent\Builder;
use Filament\Tables\Table;

class VolunteersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('last_name')
            ->columns([
                TextColumn::make('last_name')->searchable()->sortable(),
                TextColumn::make('first_name')->searchable()->sortable(),
                TextColumn::make('cell_phone')->searchable()->toggleable(),
                TextColumn::make('email')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('badge_code')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('defaultMinistry.name')->label('Default ministry')->toggleable(),
                TextColumn::make('last_checked_in_at')->label('Last check-in')->since()->sortable(),
                IconColumn::make('active')->boolean(),
            ])
            ->filters([
                TernaryFilter::make('active')->default(true),
                SelectFilter::make('not_seen')
                    ->label('Not seen in')
                    ->options([30 => '30 days', 60 => '60 days', 90 => '90 days', 180 => '6 months', 365 => '1 year'])
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $days) => $q
                        ->where(fn ($q) => $q->whereNull('last_checked_in_at')
                            ->orWhere('last_checked_in_at', '<', now()->subDays((int) $days))))),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ]);
    }
}
