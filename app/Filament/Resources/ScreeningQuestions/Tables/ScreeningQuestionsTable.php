<?php

namespace App\Filament\Resources\ScreeningQuestions\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class ScreeningQuestionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->columns([
                TextColumn::make('question')->wrap()->searchable(),
                TextColumn::make('expected_answer')->label('Allows check-in')
                    ->formatStateUsing(fn (bool $state) => $state ? 'Yes' : 'No')
                    ->badge(),
                ToggleColumn::make('active'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
